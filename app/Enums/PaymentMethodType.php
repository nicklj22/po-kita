<?php

namespace App\Enums;

enum PaymentMethodType: string
{
    case Bank = 'bank';
    case Ewallet = 'ewallet';
    case Qris = 'qris';

    public function label(): string
    {
        return match ($this) {
            self::Bank => __('Bank transfer'),
            self::Ewallet => __('E-wallet'),
            self::Qris => __('QRIS'),
        };
    }
}
