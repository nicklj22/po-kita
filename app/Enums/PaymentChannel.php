<?php

namespace App\Enums;

enum PaymentChannel: string
{
    case Midtrans = 'midtrans';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Midtrans => __('Midtrans'),
            self::Manual => __('Transfer proof'),
        };
    }
}
