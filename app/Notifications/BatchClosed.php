<?php

namespace App\Notifications;

use App\Models\Batch;
use App\Models\User;

class BatchClosed extends SellerAlert
{
    public function __construct(public Batch $batch, public bool $soldOut)
    {
        parent::__construct();
    }

    public function toArray(User $notifiable): array
    {
        return [
            'title' => __(':batch closed', ['batch' => $this->batch->title]),
            'body' => $this->soldOut
                ? __('Every product sold out, so it closed before its closing time. The recap lists what to buy or make.')
                : __('Its closing time passed. The recap lists what to buy or make.'),
            'url' => route('batches.recap', $this->batch, false),
        ];
    }
}
