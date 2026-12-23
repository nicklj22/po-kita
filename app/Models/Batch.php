<?php

namespace App\Models;

use App\Enums\BatchStatus;
use App\Enums\DeliveryMethod;
use App\Enums\DpType;
use App\Enums\PaymentStatus;
use App\Models\Concerns\KeepsOldLinks;
use App\Notifications\Channels\WhatsAppChannel;
use Carbon\CarbonImmutable;
use Database\Factories\BatchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * @property int $id
 * @property int $store_id
 * @property string $title
 * @property string $slug
 * @property BatchStatus $status
 * @property CarbonImmutable $opens_at
 * @property CarbonImmutable $closes_at
 * @property DpType $dp_type
 * @property int $dp_value
 * @property int|null $payment_window_hours
 * @property bool $allow_shipping
 * @property int|null $flat_shipping_fee
 * @property bool $allow_pickup
 * @property string|null $pickup_location
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['title', 'slug', 'opens_at', 'closes_at', 'dp_type', 'dp_value', 'payment_window_hours', 'allow_shipping', 'flat_shipping_fee', 'allow_pickup', 'pickup_location'])]
class Batch extends Model
{
    /** @use HasFactory<BatchFactory> */
    use HasFactory;

    use KeepsOldLinks;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => BatchStatus::Draft->value,
        'dp_type' => DpType::None->value,
        'dp_value' => 0,
        'allow_shipping' => true,
        'allow_pickup' => false,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => BatchStatus::class,
            'opens_at' => 'datetime',
            'closes_at' => 'datetime',
            'dp_type' => DpType::class,
            'dp_value' => 'integer',
            'payment_window_hours' => 'integer',
            'allow_shipping' => 'boolean',
            'flat_shipping_fee' => 'integer',
            'allow_pickup' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * Each loaded product gets this batch as its `batch`, so a list of products does not load it again.
     *
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class)->chaperone();
    }

    /**
     * Each loaded order gets this batch as its `batch`, as with the products.
     *
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class)->chaperone();
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function activeOrders(): HasMany
    {
        return $this->orders()->active();
    }

    /**
     * The orders that still count and have an email, one per address, so a buyer with several orders gets one email.
     *
     * @return Collection<int, Order>
     */
    public function ordersToEmail(): Collection
    {
        return $this->activeOrders()->whereNotNull('customer_email')->latest('id')->get()->unique('customer_email')->values();
    }

    /**
     * The orders that still count, one per WhatsApp number. Empty while no WhatsApp gateway is set up.
     *
     * @return Collection<int, Order>
     */
    public function ordersToMessage(): Collection
    {
        return WhatsAppChannel::isOn()
            ? $this->activeOrders()->latest('id')->get()->filter(WhatsAppChannel::reaches(...))->unique('customer_whatsapp')->values()
            : new Collection;
    }

    /**
     * @return HasMany<BatchUpdate, $this>
     */
    public function updates(): HasMany
    {
        return $this->hasMany(BatchUpdate::class);
    }

    /**
     * Active orders still waiting for their first payment.
     *
     * @return HasMany<Order, $this>
     */
    public function unpaidOrders(): HasMany
    {
        return $this->activeOrders()->where('payment_status', PaymentStatus::Unpaid);
    }

    /**
     * Checked on every order, so the deadline holds even when the scheduler is not running.
     */
    public function isAcceptingOrders(): bool
    {
        return $this->status === BatchStatus::Open
            && now()->greaterThanOrEqualTo($this->opens_at)
            && now()->lessThan($this->closes_at)
            && $this->store->user->suspended_at === null;
    }

    /**
     * Buyers can no longer order once the closing time passes, so seller pages show an open batch as closed
     * from then on, before the hourly job saves it.
     */
    public function displayStatus(): BatchStatus
    {
        return $this->status === BatchStatus::Open && now()->greaterThanOrEqualTo($this->closes_at)
            ? BatchStatus::Closed
            : $this->status;
    }

    /**
     * @return list<DeliveryMethod>
     */
    public function deliveryMethods(): array
    {
        return array_values(array_filter([
            $this->allow_shipping ? DeliveryMethod::Shipping : null,
            $this->allow_pickup ? DeliveryMethod::Pickup : null,
        ]));
    }

    /**
     * What a new order pays for delivery. Null means the seller sets the fee per order later.
     */
    public function shippingFeeFor(DeliveryMethod $method): ?int
    {
        return $method === DeliveryMethod::Pickup ? 0 : $this->flat_shipping_fee;
    }

    /**
     * Percentages round up to whole rupiah, and no down payment exceeds the subtotal. Shipping is not part of it.
     */
    public function dpAmountFor(int $subtotal): int
    {
        return match ($this->dp_type) {
            DpType::None => 0,
            DpType::Percent => min((int) ceil($subtotal * $this->dp_value / 100), $subtotal),
            DpType::Fixed => min($this->dp_value, $subtotal),
        };
    }

    /**
     * Prices the buyer's items from the loaded products. Items whose product or variant is gone are left out,
     * and a product with variants needs one.
     *
     * @param  array<int, array{product_id: int, variant_id: int|null, qty: int}>  $items
     * @return Collection<int, array{product: Product, variant: ProductVariant|null, name: string, unit_price: int, qty: int}>
     */
    public function priceItems(array $items): Collection
    {
        return collect($items)->map(function (array $item) {
            $product = $this->products->firstWhere('id', $item['product_id']);
            $variant = $product?->variants->firstWhere('id', $item['variant_id']);

            if ($product === null || $variant?->id !== $item['variant_id'] || ($variant === null && $product->variants->isNotEmpty())) {
                return null;
            }

            return [
                'product' => $product,
                'variant' => $variant,
                'name' => $variant === null ? $product->name : "{$product->name} ({$variant->name})",
                'unit_price' => $product->price + ($variant->extra_price ?? 0),
                'qty' => $item['qty'],
            ];
        })->filter()->values();
    }

    /**
     * The hourly job may not have run yet, and a list or export should not call an expired order unpaid.
     */
    public function expireOverdueOrders(): void
    {
        $this->orders()->overdue()->get()->each(fn (Order $order) => $order->expireIfOverdue());
    }

    /**
     * What the seller has to buy or make: committed orders' items per product, then per copied item name,
     * so a renamed or removed variant keeps its own line.
     *
     * @return Collection<int, array{product: Product, qty: int, total: int, lines: Collection<int, array{name: string, qty: int, total: int}>}>
     */
    public function recap(): Collection
    {
        return $this->products()
            ->whereHas('committedOrderItems')
            ->with(['committedOrderItems' => fn ($items) => $items->orderBy('item_name')->orderBy('id')])
            ->orderBy('id')
            ->get()
            ->map(function (Product $product) {
                $lines = [];
                $qty = 0;
                $total = 0;

                foreach ($product->committedOrderItems->filter(fn (OrderItem $item) => $item->availableQty() > 0) as $item) {
                    $line = $lines[$item->item_name] ?? ['name' => $item->item_name, 'qty' => 0, 'total' => 0];
                    $line['qty'] += $item->availableQty();
                    $line['total'] += $item->total();
                    $lines[$item->item_name] = $line;

                    $qty += $item->availableQty();
                    $total += $item->total();
                }

                return ['product' => $product, 'qty' => $qty, 'total' => $total, 'lines' => collect(array_values($lines))];
            })
            ->reject(fn (array $product) => $product['lines']->isEmpty())
            ->values();
    }

    /**
     * Checks the move against the current row, locked, so the closing job or another tab
     * cannot overwrite a status the seller changed after this copy was loaded.
     * An open batch past its closing time also moves on as the closed batch the seller sees.
     *
     * @throws ValidationException when the move is not allowed
     */
    public function updateStatus(BatchStatus $status): void
    {
        DB::transaction(function () use ($status) {
            $fresh = self::query()->lockForUpdate()->findOrFail($this->id);
            $this->setRawAttributes($fresh->getAttributes(), sync: true);

            if (! $this->status->canMoveTo($status) && ! $this->displayStatus()->canMoveTo($status)) {
                throw ValidationException::withMessages([
                    'status' => __('A batch that is :from cannot be changed to :to.', [
                        'from' => strtolower($this->displayStatus()->label()),
                        'to' => strtolower($status->label()),
                    ]),
                ]);
            }

            if ($status === BatchStatus::Open) {
                $this->ensureReadyToOpen();
            }

            $this->status = $status;
            $this->save();
        });
    }

    /**
     * Orders with money received fill every product's quota, so the batch can close early. Unpaid orders do not count:
     * the seller may still cancel them, and a closed batch cannot reopen. Needs the `withCommittedQuantity()` scope.
     */
    public function isSoldOut(): bool
    {
        return $this->products->isNotEmpty()
            && $this->products->every(fn (Product $product) => $product->quota !== null && (int) $product->committed_quantity >= $product->quota);
    }

    /**
     * @throws ValidationException when buyers could not order or pay yet
     */
    private function ensureReadyToOpen(): void
    {
        if (! $this->products()->exists()) {
            throw ValidationException::withMessages(['status' => __('Add at least one product before opening the batch.')]);
        }

        if (now()->greaterThanOrEqualTo($this->closes_at)) {
            throw ValidationException::withMessages(['status' => __('Set a closing time in the future before opening the batch.')]);
        }

        if (! $this->store->paymentMethods()->exists()) {
            throw ValidationException::withMessages(['status' => __('Add a payment account before opening the batch, so buyers know where to pay.')]);
        }
    }

    /**
     * A draft for the next round, open for as many days as this one and closing at the same hour, with its own copies of the products and images.
     */
    public function duplicate(): self
    {
        return DB::transaction(function () {
            $title = $this->nextTitle();
            $opensAt = now()->startOfMinute();

            $copy = $this->replicate(['status'])->fill([
                'title' => $title,
                'slug' => self::freeSlug($title),
                'opens_at' => $opensAt,
                'closes_at' => $opensAt->addDays(max(1, (int) round($this->opens_at->diffInDays($this->closes_at))))->setTimeFrom($this->closes_at),
            ]);
            $copy->status = BatchStatus::Draft;
            $copy->save();

            foreach ($this->products()->with('variants')->oldest('id')->get() as $product) {
                $newProduct = $copy->products()->create([...$product->only(['name', 'price', 'quota']), 'image_path' => $product->copyImage()]);
                $newProduct->variants()->createMany($product->variants->sortBy('id')->map->only(['name', 'extra_price'])->all());
            }

            return $copy;
        });
    }

    /**
     * "PO Snack Batch 7" becomes "PO Snack Batch 8". Four digits are left alone, because they are usually a year.
     */
    private function nextTitle(): string
    {
        return (string) preg_replace_callback('/(?<!\d)\d{1,3}$/', fn (array $number) => (string) ((int) $number[0] + 1), $this->title);
    }

    /**
     * The title as a link, with a number behind it if a batch uses or used that link.
     */
    private static function freeSlug(string $title): string
    {
        $slug = Str::slug(Str::limit($title, 55, '')) ?: 'po';
        $candidate = $slug;

        for ($number = 2; self::query()->where('slug', $candidate)->exists() || OldLink::query()->where('slug', $candidate)->whereNotNull('batch_id')->exists(); $number++) {
            $candidate = "{$slug}-{$number}";
        }

        return $candidate;
    }
}
