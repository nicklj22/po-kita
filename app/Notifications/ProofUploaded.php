<?php

namespace App\Notifications;

use App\Models\Payment;
use App\Models\User;

class ProofUploaded extends SellerAlert
{
    public function __construct(public Payment $payment)
    {
        parent::__construct();
    }

    public function toArray(User $notifiable): array
    {
        return [
            'title' => __('Transfer proof for order :code', ['code' => $this->payment->order->code]),
            'body' => __(':name sent a proof for the :payment of :amount. Check it on the Payments page.', [
                'name' => $this->payment->order->customer_name,
                'payment' => strtolower($this->payment->type->label()),
                'amount' => rupiah($this->payment->amount),
            ]),
            'url' => route('payments.index', [], false),
        ];
    }
}
