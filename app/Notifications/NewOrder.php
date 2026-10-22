<?php

namespace App\Notifications;

use App\Models\Order;
use App\Models\User;

class NewOrder extends SellerAlert
{
    public function __construct(public Order $order)
    {
        parent::__construct();
    }

    public function toArray(User $notifiable): array
    {
        return [
            'title' => __('New order :code', ['code' => $this->order->code]),
            'body' => __(':name ordered :amount from :batch.', [
                'name' => $this->order->customer_name,
                'amount' => rupiah($this->order->subtotal),
                'batch' => $this->order->batch->title,
            ]),
            'url' => route('orders.show', $this->order, false),
        ];
    }
}
