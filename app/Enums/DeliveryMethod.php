<?php

namespace App\Enums;

enum DeliveryMethod: string
{
    case Shipping = 'shipping';
    case Pickup = 'pickup';

    public function label(): string
    {
        return match ($this) {
            self::Shipping => __('Shipping'),
            self::Pickup => __('Pickup'),
        };
    }
}
