<?php

namespace App\Notifications;

use App\Models\Review;
use App\Models\User;

class NewReview extends SellerAlert
{
    public function __construct(public Review $review)
    {
        parent::__construct();
    }

    public function toArray(User $notifiable): array
    {
        return [
            'title' => __('New review for order :code', ['code' => $this->review->order->code]),
            'body' => __(':name gave :rating of 5 for :batch.', [
                'name' => $this->review->order->customer_name,
                'batch' => $this->review->order->batch->title,
                'rating' => $this->review->rating,
            ]),
            'url' => route('orders.show', $this->review->order, false),
        ];
    }
}
