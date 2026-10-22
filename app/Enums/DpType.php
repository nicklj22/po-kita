<?php

namespace App\Enums;

enum DpType: string
{
    case None = 'none';
    case Percent = 'percent';
    case Fixed = 'fixed';

    public function label(): string
    {
        return match ($this) {
            self::None => __('No down payment'),
            self::Percent => __('Percentage of the order'),
            self::Fixed => __('Fixed amount'),
        };
    }
}
