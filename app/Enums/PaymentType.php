<?php

namespace App\Enums;

enum PaymentType: string
{
    case Dp = 'dp';
    case Final = 'final';
    case Full = 'full';

    public function label(): string
    {
        return match ($this) {
            self::Dp => __('Down payment'),
            self::Final => __('Remaining payment'),
            self::Full => __('Full payment'),
        };
    }
}
