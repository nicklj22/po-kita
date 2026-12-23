<?php

namespace App\Models;

use App\Enums\BatchStatus;
use App\Enums\DeliveryMethod;
use App\Enums\FulfillmentStatus;
use App\Enums\OrderEventType;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Notifications\ItemsUnavailable;
use App\Notifications\OrderCancelled;
use App\Notifications\OrderReady;
use App\Notifications\OrderShipped;
use App\Notifications\PaymentConfirmed;
use App\Notifications\RefundSent;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\OrderFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Notifications\RoutesNotifications;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * @property int $id
 * @property int $batch_id
 * @property string $code
 * @property string $customer_name
 * @property string $customer_whatsapp
 * @property string|null $customer_email
 * @property DeliveryMethod $delivery_method
 * @property string|null $shipping_address
 * @property int $subtotal
 * @property int|null $shipping_fee
 * @property int $dp_amount
 * @property int $amount_paid
 * @property PaymentStatus $payment_status
 * @property FulfillmentStatus $fulfillment_status
 * @property string|null $tracking_number
 * @property CarbonImmutable|null $payment_due_at
 * @property string|null $locale
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'code',
    'customer_name',
    'customer_whatsapp',
    'customer_email',
    'delivery_method',
    'shipping_address',
    'tracking_number',
])]
class Order extends Model implements HasLocalePreference
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory, RoutesNotifications;

    /**
     * An Indonesian mobile number the way whatsapp_number() saves it.
     */
    public const WHATSAPP_NUMBER = '/^628[0-9]{7,11}$/';

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'delivery_method' => DeliveryMethod::Shipping->value,
        'shipping_fee' => 0,
        'dp_amount' => 0,
        'amount_paid' => 0,
        'payment_status' => PaymentStatus::Unpaid->value,
        'fulfillment_status' => FulfillmentStatus::Pending->value,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'delivery_method' => DeliveryMethod::class,
            'subtotal' => 'integer',
            'shipping_fee' => 'integer',
            'dp_amount' => 'integer',
            'amount_paid' => 'integer',
            'payment_status' => PaymentStatus::class,
            'fulfillment_status' => FulfillmentStatus::class,
            'payment_due_at' => 'datetime',
        ];
    }

    /**
     * The down payment set at checkout, but never more than the items still cost. The saved amount stays, so it
     * counts again when a missing piece is found after all.
     *
     * @return Attribute<int, int>
     */
    protected function dpAmount(): Attribute
    {
        return Attribute::get(fn (int|string $value) => min((int) $value, $this->subtotal ?? (int) $value));
    }

    /**
     * @return BelongsTo<Batch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * @return HasMany<OrderEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class);
    }

    /**
     * Adds a line to the order's history, in the same transaction as the change itself.
     * Without a user it is the buyer or the system.
     */
    public function logEvent(OrderEventType $type, ?int $amount = null, ?string $message = null, ?int $userId = null, ?CarbonInterface $at = null): void
    {
        $this->events()->create(['type' => $type, 'amount' => $amount, 'message' => $message, 'user_id' => $userId, 'created_at' => $at ?? now()]);
    }

    /**
     * @return HasMany<Refund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasOne<Review, $this>
     */
    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    protected static function booted(): void
    {
        static::creating(function (Order $order): void {
            $order->locale ??= app()->getLocale();
        });
    }

    /**
     * Buyer emails use the language the buyer ordered in.
     */
    public function preferredLocale(): ?string
    {
        return $this->locale;
    }

    /**
     * Buyer emails go to the address given at checkout, if any.
     */
    public function routeNotificationForMail(): ?string
    {
        return $this->customer_email;
    }

    /**
     * Orders that still hold quota. The payment deadline is part of the query, so an overdue order gives
     * its quota back on time, even before anything marks it expired.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereNotIn('payment_status', [PaymentStatus::Expired, PaymentStatus::Refunded])
            ->where('fulfillment_status', '!=', FulfillmentStatus::Cancelled)
            ->whereNot(fn (Builder $query) => $query->overdue());
    }

    /**
     * Unpaid orders past their payment deadline, the same rule as `isOverdue()`.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function overdue(Builder $query): void
    {
        $query->where('payment_status', PaymentStatus::Unpaid)
            ->where('fulfillment_status', FulfillmentStatus::Pending)
            ->whereNotNull('payment_due_at')
            ->where('payment_due_at', '<=', now())
            ->whereDoesntHave('payments', fn (Builder $payments) => $payments
                ->where('status', PaymentAttemptStatus::Pending));
    }

    /**
     * Orders the seller has to supply: still active, with the down payment or the full amount received.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function committed(Builder $query): void
    {
        $query->active()->whereIn('payment_status', [PaymentStatus::DpPaid, PaymentStatus::Paid]);
    }

    /**
     * The seller's order list filters. Unknown statuses are ignored, and a search that looks
     * like a phone number also matches the saved 628… form.
     *
     * @param  Builder<self>  $query
     * @param  array<string, mixed>  $filters
     */
    #[Scope]
    protected function filter(Builder $query, array $filters): void
    {
        $payment = PaymentStatus::tryFrom((string) ($filters['payment'] ?? ''));
        $fulfillment = FulfillmentStatus::tryFrom((string) ($filters['fulfillment'] ?? ''));
        $search = trim((string) ($filters['search'] ?? ''));

        $query->when($payment, fn (Builder $query) => $query->where('payment_status', $payment))
            ->when($fulfillment, fn (Builder $query) => $query->where('fulfillment_status', $fulfillment))
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search) {
                $query->whereLike('code', '%'.Str::upper($search).'%')
                    ->orWhereLike('customer_name', "%{$search}%");

                if (preg_match('/^\+?[0-9][0-9 -]*$/', $search)) {
                    $query->orWhereLike('customer_whatsapp', '%'.whatsapp_number($search).'%')
                        ->orWhereLike('customer_whatsapp', '%'.preg_replace('/\D/', '', $search).'%');
                }
            }));
    }

    /**
     * Items plus shipping. A fee the seller has not set yet counts as nothing until they do.
     */
    public function total(): int
    {
        return $this->subtotal + ($this->shipping_fee ?? 0);
    }

    public function amountDue(): int
    {
        return $this->total() - $this->amount_paid;
    }

    public function awaitsShippingFee(): bool
    {
        return $this->delivery_method === DeliveryMethod::Shipping && $this->shipping_fee === null;
    }

    /**
     * An order without a down payment is partly paid when its shipping fee came after the payment.
     */
    public function paymentLabel(): string
    {
        return $this->payment_status === PaymentStatus::DpPaid && $this->dp_amount === 0
            ? __('Partly paid')
            : $this->payment_status->label();
    }

    /**
     * Until the order is on its way the seller can still change what it costs.
     */
    public function canChangeItems(): bool
    {
        return in_array($this->fulfillment_status, [FulfillmentStatus::Pending, FulfillmentStatus::Processing, FulfillmentStatus::Ready], true)
            && ! in_array($this->payment_status, [PaymentStatus::Expired, PaymentStatus::Refunded], true)
            && $this->batch->status !== BatchStatus::Cancelled;
    }

    public function canChangeShippingFee(): bool
    {
        return $this->delivery_method === DeliveryMethod::Shipping && $this->canChangeItems();
    }

    /**
     * Money the seller has to send back: everything of a cancelled order, otherwise what the buyer paid over the total.
     */
    public function refundOwed(): int
    {
        return match (true) {
            $this->payment_status === PaymentStatus::Refunded => 0,
            $this->fulfillment_status === FulfillmentStatus::Cancelled => $this->amount_paid,
            default => max(0, -$this->amountDue()),
        };
    }

    /**
     * Money the buyer paid and did not get back.
     */
    public function amountKept(): int
    {
        return $this->payment_status === PaymentStatus::Refunded ? 0 : $this->amount_paid;
    }

    /**
     * Takes pieces the seller could not buy off the order and its total. They keep their quota, because there
     * are none left to sell.
     *
     * @param  array<int, int>  $quantities  unavailable pieces by item id; items left out stay as they are
     *
     * @throws ValidationException when the order is already sent or no longer active, or nothing would be left
     */
    public function setUnavailable(array $quantities): void
    {
        DB::transaction(function () use ($quantities) {
            $this->refreshLocked();

            if (! $this->canChangeItems() || $this->isOverdue()) {
                throw ValidationException::withMessages(['unavailable' => __('The items of this order can no longer change.')]);
            }

            $items = $this->items()->oldest('id')->get();

            foreach ($items as $item) {
                $item->unavailable_qty = max(0, min($quantities[$item->id] ?? $item->unavailable_qty, $item->qty));
            }

            if ($items->sum(fn (OrderItem $item) => $item->availableQty()) === 0) {
                throw ValidationException::withMessages(['unavailable' => __('Nothing would be left in this order. Cancel it instead.')]);
            }

            if (! $items->contains(fn (OrderItem $item) => $item->isDirty())) {
                return;
            }

            $items->each->save();
            $this->setRelation('items', $items);
            $this->subtotal = $items->sum(fn (OrderItem $item) => $item->total());
            $this->updatePaidStatus();
            $this->save();

            $missing = $items->where('unavailable_qty', '>', 0)->map(fn (OrderItem $item) => "{$item->unavailable_qty} × {$item->item_name}")->join(', ');
            $this->logEvent(OrderEventType::ItemsChanged, $this->total(), Str::limit($missing, 250), Auth::user()?->id);

            if ($missing !== '') {
                $this->notify(new ItemsUnavailable($missing));
            } else {
                $this->askAgainWhenReady();
            }
        });
    }

    /**
     * A buyer who was already asked to pay a ready order gets the email again with the new amount. While their
     * transfer proof is waiting they get nothing, because it would ask them to pay twice.
     */
    private function askAgainWhenReady(): void
    {
        if ($this->fulfillment_status === FulfillmentStatus::Ready && $this->duePayment() !== null && ! $this->hasWaitingProof()) {
            $this->notify(new OrderReady);
        }
    }

    public function hasWaitingProof(): bool
    {
        return $this->payments()->where('status', PaymentAttemptStatus::Pending)->exists();
    }

    /**
     * An order with money received is Paid once nothing is due, and partly paid when its total went up.
     */
    private function updatePaidStatus(): void
    {
        if ($this->amount_paid > 0) {
            $this->payment_status = $this->amountDue() <= 0 ? PaymentStatus::Paid : PaymentStatus::DpPaid;
        }
    }

    /**
     * Sets the fee before the order ships. An order that was fully paid owes the fee afterwards, so it goes back to partly paid.
     *
     * @throws ValidationException when the order is picked up, already sent, or no longer active
     */
    public function setShippingFee(int $fee): void
    {
        DB::transaction(function () use ($fee) {
            $this->refreshLocked();

            if (! $this->canChangeShippingFee() || $this->isOverdue()) {
                throw ValidationException::withMessages(['shipping_fee' => __('The shipping fee of this order can no longer change.')]);
            }

            $changed = $this->shipping_fee !== $fee;
            $this->shipping_fee = $fee;
            $this->updatePaidStatus();
            $this->save();

            if ($changed) {
                $this->logEvent(OrderEventType::ShippingFeeSet, $fee, userId: Auth::user()?->id);
                $this->askAgainWhenReady();
            }
        });
    }

    /**
     * A transfer proof sent in time stops the clock, because the seller may only check it after the deadline.
     * So does the seller starting on the order.
     */
    public function isOverdue(): bool
    {
        return $this->payment_status === PaymentStatus::Unpaid
            && $this->fulfillment_status === FulfillmentStatus::Pending
            && $this->payment_due_at !== null
            && now()->greaterThanOrEqualTo($this->payment_due_at)
            && ! $this->hasWaitingProof();
    }

    /**
     * @return bool whether the order was overdue and is now expired
     */
    public function expireIfOverdue(): bool
    {
        if (! $this->isOverdue()) {
            return false;
        }

        return DB::transaction(function () {
            $this->refreshLocked();

            if (! $this->isOverdue()) {
                return false;
            }

            $this->payment_status = PaymentStatus::Expired;
            $this->save();
            // The deadline is when it expired, even if nobody looked until later.
            $this->logEvent(OrderEventType::Expired, at: $this->payment_due_at);

            return true;
        });
    }

    /**
     * What the buyer can pay now: the down payment or the full amount first,
     * then the rest once the seller marks the order ready. A cancelled order or PO, or an overdue order, asks for nothing.
     */
    public function duePayment(): ?PaymentType
    {
        if ($this->fulfillment_status === FulfillmentStatus::Cancelled || $this->batch->status === BatchStatus::Cancelled || $this->isOverdue()) {
            return null;
        }

        return match ($this->payment_status) {
            PaymentStatus::Unpaid => $this->dp_amount > 0 ? PaymentType::Dp : PaymentType::Full,
            PaymentStatus::DpPaid => $this->fulfillment_status === FulfillmentStatus::Ready ? PaymentType::Final : null,
            default => null,
        };
    }

    public function amountFor(PaymentType $type): int
    {
        return $type === PaymentType::Dp ? $this->dp_amount : $this->amountDue();
    }

    /**
     * A suspended seller's buyers cannot send a payment or get reminders.
     */
    public function sellerIsSuspended(): bool
    {
        return $this->batch->store->user->suspended_at !== null;
    }

    /**
     * Saves a transfer proof for the payment that is due, with the order row locked.
     *
     * @throws ValidationException when the seller is suspended, the payment deadline has passed, nothing is due, or an earlier proof is still waiting for the seller
     */
    public function startPayment(string $proofPath): Payment
    {
        return DB::transaction(function () use ($proofPath) {
            $this->refreshLocked();

            if ($this->sellerIsSuspended()) {
                throw ValidationException::withMessages(['payment' => __('This store is not taking payments right now.')]);
            }

            if ($this->payment_status === PaymentStatus::Expired || $this->isOverdue()) {
                throw ValidationException::withMessages(['payment' => __('This order has expired, so it can no longer be paid.')]);
            }

            $type = $this->duePayment();

            if ($type === null) {
                throw ValidationException::withMessages(['payment' => __('This order has nothing to pay right now.')]);
            }

            if ($this->hasWaitingProof()) {
                throw ValidationException::withMessages(['payment' => __('The seller is still checking your transfer proof.')]);
            }

            $payment = $this->payments()->forceCreate([
                'type' => $type,
                'amount' => $this->amountFor($type),
                'proof_path' => $proofPath,
            ]);
            $this->logEvent(OrderEventType::ProofSent, $payment->amount);

            return $payment;
        });
    }

    /**
     * Marks a payment the seller has confirmed as paid, with the order row locked.
     * Only a pending payment counts, so a second approval counts once.
     * Money confirmed after a refund has to go back too, so the order is open again for a second refund.
     *
     * @return bool whether the payment was pending and is now recorded
     */
    public function recordPayment(Payment $payment): bool
    {
        return DB::transaction(function () use ($payment) {
            $this->refreshLocked();

            if ($this->payments()->lockForUpdate()->findOrFail($payment->id)->status !== PaymentAttemptStatus::Pending) {
                return false;
            }

            $payment->status = PaymentAttemptStatus::Paid;
            $payment->paid_at = now();
            $payment->save();
            $this->logEvent(OrderEventType::PaymentReceived, $payment->amount, userId: $payment->verified_by);

            // After a refund only this payment is still with the seller.
            $this->amount_paid = $this->amountKept() + $payment->amount;
            $this->payment_status = $this->amountDue() <= 0 ? PaymentStatus::Paid : PaymentStatus::DpPaid;
            $this->save();

            $this->notify(new PaymentConfirmed($payment, $this));

            return true;
        });
    }

    /**
     * Marks a down-payment order ready, which asks the buyer for the rest (amountDue()).
     *
     * @throws ValidationException when the down payment is not paid or the order is past Processing
     */
    public function requestFinalPayment(): void
    {
        DB::transaction(function () {
            $this->refreshLocked();

            if ($this->payment_status !== PaymentStatus::DpPaid) {
                throw ValidationException::withMessages([
                    'order' => __('Only an order with a paid down payment can be asked for the rest.'),
                ]);
            }

            if ($this->fulfillment_status === FulfillmentStatus::Pending) {
                $this->updateFulfillmentStatus(FulfillmentStatus::Processing);
            }

            $this->updateFulfillmentStatus(FulfillmentStatus::Ready);
        });
    }

    /**
     * Records that the seller sent back what refundOwed() says. A cancelled order becomes Refunded, which releases
     * its quota. An active order goes on with only the money it costs.
     *
     * @throws ValidationException when nothing has to be sent back, or the shipping fee is still missing
     */
    public function markRefunded(string $proofPath): Refund
    {
        return DB::transaction(function () use ($proofPath) {
            $this->refreshLocked();
            $cancelled = $this->fulfillment_status === FulfillmentStatus::Cancelled;
            $amount = $this->refundOwed();

            if ($amount === 0) {
                throw ValidationException::withMessages(['order' => $cancelled || $this->amount_paid === 0
                    ? __('This order has no payment to refund.')
                    : __('Cancel the order before you mark it refunded.')]);
            }

            if (! $cancelled && $this->awaitsShippingFee()) {
                throw ValidationException::withMessages(['order' => __('Set the shipping fee first, so it comes off the refund.')]);
            }

            if ($cancelled) {
                $this->payment_status = PaymentStatus::Refunded;
            } else {
                $this->amount_paid -= $amount;
            }

            $this->save();
            $refund = $this->refunds()->create(['amount' => $amount, 'proof_path' => $proofPath]);
            $this->logEvent(OrderEventType::Refunded, $amount, userId: Auth::user()?->id);
            $this->notify(new RefundSent($refund));

            return $refund;
        });
    }

    /**
     * Checks the move against the current row, locked, so a stale copy from another tab
     * or a bulk update cannot move an order that has changed since it was loaded. Ready and Shipped email the buyer.
     * Once the PO is cancelled its orders can only be cancelled (and refunded), or completed if the buyer already has or gets them.
     * An expired order can only be cancelled, because it no longer holds its items. The buyer of an expired order or
     * a cancelled PO already knows that it stopped, so only the cancelling of a live order emails them.
     *
     * @throws ValidationException when the move is not allowed
     */
    public function updateFulfillmentStatus(FulfillmentStatus $status): void
    {
        DB::transaction(function () use ($status) {
            $this->refreshLocked();

            if (! $this->fulfillment_status->canMoveTo($status)) {
                throw ValidationException::withMessages([
                    'fulfillment_status' => __('An order that is :from cannot move to :to.', ['from' => strtolower($this->fulfillment_status->label()), 'to' => strtolower($status->label())]),
                ]);
            }

            $batchCancelled = $this->batch()->where('status', BatchStatus::Cancelled)->exists();
            $expired = $this->payment_status === PaymentStatus::Expired || $this->isOverdue();

            if ($batchCancelled && in_array($status, [FulfillmentStatus::Processing, FulfillmentStatus::Ready, FulfillmentStatus::Shipped, FulfillmentStatus::PickedUp], true)) {
                throw ValidationException::withMessages([
                    'fulfillment_status' => __('This PO was cancelled, so its orders can only be cancelled.'),
                ]);
            }

            if ($expired && $status !== FulfillmentStatus::Cancelled) {
                throw ValidationException::withMessages([
                    'fulfillment_status' => __('This order expired because it was not paid in time.'),
                ]);
            }

            if ($status === ($this->delivery_method === DeliveryMethod::Pickup ? FulfillmentStatus::Shipped : FulfillmentStatus::PickedUp)) {
                throw ValidationException::withMessages([
                    'fulfillment_status' => $status === FulfillmentStatus::Shipped
                        ? __('The buyer picks this order up, so it cannot be shipped.')
                        : __('This order is shipped to the buyer, so it cannot be picked up.'),
                ]);
            }

            if ($status === FulfillmentStatus::Ready && $this->awaitsShippingFee()) {
                throw ValidationException::withMessages([
                    'fulfillment_status' => __('Set the shipping fee before you mark this order ready, so the buyer pays everything at once.'),
                ]);
            }

            if ($status === FulfillmentStatus::Shipped && $this->payment_status !== PaymentStatus::Paid) {
                throw ValidationException::withMessages([
                    'fulfillment_status' => __('An order must be fully paid before it ships.'),
                ]);
            }

            if ($status === FulfillmentStatus::PickedUp && $this->payment_status !== PaymentStatus::Paid) {
                throw ValidationException::withMessages([
                    'fulfillment_status' => __('An order must be fully paid before it is picked up.'),
                ]);
            }

            $this->fulfillment_status = $status;
            $this->save();
            $this->logEvent(OrderEventType::from($status->value), userId: Auth::user()?->id);

            if ($status === FulfillmentStatus::Ready) {
                $this->notify(new OrderReady);
            }

            if ($status === FulfillmentStatus::Shipped) {
                $this->notify(new OrderShipped);
            }

            if ($status === FulfillmentStatus::Cancelled && ! $batchCancelled && ! $expired) {
                $this->notify(new OrderCancelled);
            }
        });
    }

    /**
     * Only a buyer who has the goods can judge them. A partial refund does not take that away.
     */
    public function canBeReviewed(): bool
    {
        return $this->fulfillment_status === FulfillmentStatus::Completed;
    }

    /**
     * An order has one review, so saving again changes it. With the order row locked, a double tap saves one too.
     *
     * @throws ValidationException when the order is not completed
     */
    public function saveReview(int $rating, ?string $comment): Review
    {
        return DB::transaction(function () use ($rating, $comment) {
            $this->refreshLocked();

            if (! $this->canBeReviewed()) {
                throw ValidationException::withMessages(['review' => __('You can review this order once it is completed.')]);
            }

            return $this->review()->updateOrCreate([], ['rating' => $rating, 'comment' => $comment]);
        });
    }

    /**
     * The buyer's name on a public page: "Eka Putri" becomes "Eka P.". A single name is the full name, so only its first
     * letter shows. Everything that is not a letter is left out, because some buyers type their phone number here.
     */
    public function shortCustomerName(): string
    {
        preg_match_all("/\p{L}[\p{L}\p{M}'’-]*/u", $this->customer_name, $matches);
        $words = $matches[0];
        $initial = Str::upper(Str::substr((string) end($words), 0, 1)).'.';

        return match (count($words)) {
            0 => __('Buyer'),
            1 => $initial,
            default => Str::ucfirst($words[0]).' '.$initial,
        };
    }

    /**
     * After a rejected proof the buyer gets a full payment window again, because the old deadline may have
     * passed while the seller was checking. The order held its items all that time. If the seller has removed the
     * time limit since then, the order has none either.
     */
    public function restartPaymentWindow(): void
    {
        if ($this->payment_status !== PaymentStatus::Unpaid || $this->payment_due_at === null) {
            return;
        }

        $hours = $this->batch->payment_window_hours;
        $this->payment_due_at = $hours === null ? null : $this->payment_due_at->max(now()->addHours($hours));
        $this->save();
    }

    private function refreshLocked(): void
    {
        $fresh = self::query()->lockForUpdate()->findOrFail($this->id);
        $this->setRawAttributes($fresh->getAttributes(), sync: true);
    }
}
