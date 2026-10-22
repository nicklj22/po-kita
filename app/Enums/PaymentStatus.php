<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Unpaid = 'unpaid';
    case DpPaid = 'dp_paid';
    case Paid = 'paid';
    case Expired = 'expired';
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => __('Unpaid'),
            self::DpPaid => __('Down payment paid'),
            self::Paid => __('Paid'),
            self::Expired => __('Expired'),
            self::Refunded => __('Refunded'),
        };
    }
}
