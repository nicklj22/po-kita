<?php

namespace App\Enums;

/**
 * The fulfilment steps have the same values as in FulfillmentStatus.
 */
enum OrderEventType: string
{
    case Placed = 'placed';
    case ProofSent = 'proof_sent';
    case ProofRejected = 'proof_rejected';
    case PaymentReceived = 'payment_received';
    case ShippingFeeSet = 'shipping_fee_set';
    case ItemsChanged = 'items_changed';
    case Processing = 'processing';
    case Ready = 'ready';
    case Shipped = 'shipped';
    case PickedUp = 'picked_up';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';
    case Expired = 'expired';

    public function isByBuyer(): bool
    {
        return in_array($this, [self::Placed, self::ProofSent], true);
    }
}
