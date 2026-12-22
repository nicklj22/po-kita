<?php

namespace App\Models;

use App\Enums\OrderEventType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line in an order's history. Written only by the Order model, and never changed afterwards.
 *
 * @property int $id
 * @property int $order_id
 * @property int|null $user_id
 * @property OrderEventType $type
 * @property int|null $amount
 * @property string|null $message
 * @property CarbonImmutable|null $created_at
 */
#[Fillable(['user_id', 'type', 'amount', 'message', 'created_at'])]
class OrderEvent extends Model
{
    public const UPDATED_AT = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => OrderEventType::class,
            'amount' => 'integer',
        ];
    }

    /**
     * Who did it. Empty for the buyer, who has no account, and for what the system does itself.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function text(): string
    {
        $amount = rupiah($this->amount ?? 0);

        return match ($this->type) {
            OrderEventType::Placed => __('Order placed for :amount', ['amount' => $amount]),
            OrderEventType::ProofSent => __('Transfer proof sent for :amount', ['amount' => $amount]),
            OrderEventType::ProofRejected => __('Transfer proof rejected: :reason', ['reason' => $this->message]),
            OrderEventType::PaymentReceived => __('Payment of :amount confirmed', ['amount' => $amount]),
            OrderEventType::ShippingFeeSet => __('Shipping fee set to :amount', ['amount' => $amount]),
            OrderEventType::ItemsChanged => $this->message === ''
                ? __('All items are available again, new total :amount', ['amount' => $amount])
                : __('Not available: :items. New total :amount', ['items' => $this->message, 'amount' => $amount]),
            OrderEventType::Processing => __('The seller started on the order'),
            OrderEventType::Ready => __('Order ready'),
            OrderEventType::Shipped => __('Order shipped'),
            OrderEventType::PickedUp => __('Order picked up'),
            OrderEventType::Completed => __('Order completed'),
            OrderEventType::Cancelled => __('Order cancelled'),
            OrderEventType::Refunded => __('Refund of :amount sent', ['amount' => $amount]),
            OrderEventType::Expired => __('Order expired, because it was not paid in time'),
        };
    }
}
