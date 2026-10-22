<?php

namespace App\Enums;

enum FulfillmentStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Ready = 'ready';
    case Shipped = 'shipped';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Pending'),
            self::Processing => __('Processing'),
            self::Ready => __('Ready'),
            self::Shipped => __('Shipped'),
            self::Completed => __('Completed'),
            self::Cancelled => __('Cancelled'),
        };
    }

    /**
     * Orders move one step forward at a time, and can be cancelled until they ship.
     */
    public function canMoveTo(self $next): bool
    {
        return match ($this) {
            self::Pending => in_array($next, [self::Processing, self::Cancelled], true),
            self::Processing => in_array($next, [self::Ready, self::Cancelled], true),
            self::Ready => in_array($next, [self::Shipped, self::Cancelled], true),
            self::Shipped => $next === self::Completed,
            self::Completed, self::Cancelled => false,
        };
    }
}
