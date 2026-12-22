<?php

namespace App\Console\Commands;

use App\Models\Order;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('orders:expire-unpaid')]
#[Description('Mark unpaid orders whose payment deadline has passed as expired')]
class ExpireUnpaidOrders extends Command
{
    /**
     * These orders already stopped holding quota at their deadline, so this only tidies the status.
     */
    public function handle(): void
    {
        $expired = 0;

        Order::query()->overdue()->lazyById()->each(function (Order $order) use (&$expired) {
            $expired += (int) $order->expireIfOverdue();
        });

        $this->components->info(trans_choice('{0} No unpaid orders to expire.|{1} Expired 1 unpaid order.|[2,*] Expired :count unpaid orders.', $expired));
    }
}
