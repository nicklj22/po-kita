<?php

namespace App\Enums;

enum PaymentAttemptStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Waiting'),
            self::Paid => __('Received'),
            self::Failed => __('Failed'),
            self::Rejected => __('Rejected'),
        };
    }
}
