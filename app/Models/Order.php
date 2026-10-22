<?php

namespace App\Models;

use App\Enums\BatchStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentChannel;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Notifications\OrderReady;
use App\Notifications\OrderShipped;
use App\Notifications\PaymentConfirmed;
use Carbon\CarbonImmutable;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Notifications\RoutesNotifications;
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
 * @property string $shipping_address
 * @property int $subtotal
 * @property int $dp_amount
 * @property int $amount_paid
 * @property PaymentStatus $payment_status
 * @property FulfillmentStatus $fulfillment_status
 * @property string|null $tracking_number
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'code',
    'customer_name',
    'customer_whatsapp',
    'customer_email',
    'shipping_address',
    'tracking_number',
])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory, RoutesNotifications;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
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
            'subtotal' => 'integer',
            'dp_amount' => 'integer',
            'amount_paid' => 'integer',
            'payment_status' => PaymentStatus::class,
            'fulfillment_status' => FulfillmentStatus::class,
        ];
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
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Buyer emails go to the address given at checkout, if any.
     */
    public function routeNotificationForMail(): ?string
    {
        return $this->customer_email;
    }

    /**
     * Orders that still hold quota.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereNotIn('payment_status', [PaymentStatus::Expired, PaymentStatus::Refunded])
            ->where('fulfillment_status', '!=', FulfillmentStatus::Cancelled);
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
                    $query->orWhereLike('customer_whatsapp', '%'.whatsapp_number($search).'%');
                }
            }));
    }

    public function amountDue(): int
    {
        return $this->subtotal - $this->amount_paid;
    }

    /**
     * What the buyer can pay now: the down payment or the full amount first,
     * then the rest once the seller marks the order ready. A cancelled order or PO asks for nothing.
     */
    public function duePayment(): ?PaymentType
    {
        if ($this->fulfillment_status === FulfillmentStatus::Cancelled || $this->batch->status === BatchStatus::Cancelled) {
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
     * A suspended seller's buyers cannot start a payment or get reminders. Midtrans payments already
     * started are still recorded when they settle, because the money has moved.
     */
    public function sellerIsSuspended(): bool
    {
        return $this->batch->store->user->suspended_at !== null;
    }

    /**
     * Opens an attempt for the payment that is due, with the order row locked. A pending Midtrans attempt
     * whose Snap token is under 23 hours old (tokens last 24) is reused, so the buyer gets the same payment page back.
     *
     * @throws ValidationException when the seller is suspended, nothing is due, or a transfer proof is still waiting for the seller
     */
    public function startPayment(PaymentChannel $method, ?string $proofPath = null): Payment
    {
        return DB::transaction(function () use ($method, $proofPath) {
            $this->refreshLocked();

            if ($this->sellerIsSuspended()) {
                throw ValidationException::withMessages(['payment' => 'This store is not taking payments right now.']);
            }

            $type = $this->duePayment();
            $attempts = $this->payments()->get();

            if ($type === null) {
                throw ValidationException::withMessages(['payment' => 'This order has nothing to pay right now.']);
            }

            if ($attempts->contains(fn (Payment $attempt) => $attempt->method === PaymentChannel::Manual && $attempt->status === PaymentAttemptStatus::Pending)) {
                throw ValidationException::withMessages(['payment' => 'The seller is still checking your transfer proof.']);
            }

            $amount = $this->amountFor($type);

            if ($method === PaymentChannel::Midtrans) {
                $reusable = $attempts->first(fn (Payment $attempt) => $attempt->method === PaymentChannel::Midtrans
                    && $attempt->status === PaymentAttemptStatus::Pending
                    && $attempt->type === $type
                    && $attempt->amount === $amount
                    && $attempt->snap_token !== null
                    && $attempt->created_at?->isAfter(now()->subHours(23)));

                if ($reusable !== null) {
                    return $reusable;
                }
            }

            $number = $attempts->where('method', PaymentChannel::Midtrans)->where('type', $type)->count() + 1;

            return $this->payments()->forceCreate([
                'type' => $type,
                'method' => $method,
                'amount' => $amount,
                'gateway_order_id' => $method === PaymentChannel::Midtrans ? 'POK-'.$this->code.'-'.strtoupper($type->value).'-'.$number : null,
                'proof_path' => $proofPath,
            ]);
        });
    }

    /**
     * Marks a payment the server has confirmed as paid, with the order row locked.
     * Only a pending payment counts, so a repeated webhook or a second approval counts once.
     * A refunded order stays Refunded, without an email; the seller deals with money that arrives after the refund.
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

            $this->amount_paid += $payment->amount;

            if ($this->payment_status === PaymentStatus::Refunded) {
                $this->save();

                return true;
            }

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
                    'order' => 'Only an order with a paid down payment can be asked for the rest.',
                ]);
            }

            if ($this->fulfillment_status === FulfillmentStatus::Pending) {
                $this->updateFulfillmentStatus(FulfillmentStatus::Processing);
            }

            $this->updateFulfillmentStatus(FulfillmentStatus::Ready);
        });
    }

    /**
     * Records that the seller sent the buyer's money back, which releases the order's quota.
     *
     * @throws ValidationException when the order is not cancelled, has nothing paid, or is already refunded
     */
    public function markRefunded(): void
    {
        DB::transaction(function () {
            $this->refreshLocked();

            if ($this->fulfillment_status !== FulfillmentStatus::Cancelled) {
                throw ValidationException::withMessages(['order' => 'Cancel the order before you mark it refunded.']);
            }

            if ($this->amount_paid === 0 || $this->payment_status === PaymentStatus::Refunded) {
                throw ValidationException::withMessages(['order' => 'This order has no payment to refund.']);
            }

            $this->payment_status = PaymentStatus::Refunded;
            $this->save();
        });
    }

    /**
     * Checks the move against the current row, locked, so a stale copy from another tab
     * or a bulk update cannot move an order that has changed since it was loaded. Ready and Shipped email the buyer.
     *
     * @throws ValidationException when the move is not allowed
     */
    public function updateFulfillmentStatus(FulfillmentStatus $status): void
    {
        DB::transaction(function () use ($status) {
            $this->refreshLocked();

            if (! $this->fulfillment_status->canMoveTo($status)) {
                throw ValidationException::withMessages([
                    'fulfillment_status' => "An order that is {$this->fulfillment_status->value} cannot move to {$status->value}.",
                ]);
            }

            if ($status === FulfillmentStatus::Shipped && $this->payment_status !== PaymentStatus::Paid) {
                throw ValidationException::withMessages([
                    'fulfillment_status' => 'An order must be fully paid before it ships.',
                ]);
            }

            $this->fulfillment_status = $status;
            $this->save();

            if ($status === FulfillmentStatus::Ready) {
                $this->notify(new OrderReady);
            }

            if ($status === FulfillmentStatus::Shipped) {
                $this->notify(new OrderShipped);
            }
        });
    }

    private function refreshLocked(): void
    {
        $fresh = self::query()->lockForUpdate()->findOrFail($this->id);
        $this->setRawAttributes($fresh->getAttributes(), sync: true);
    }
}
