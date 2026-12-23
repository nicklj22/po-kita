<?php

namespace App\Console\Commands;

use App\Enums\BatchStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Notifications\Channels\WhatsAppChannel;
use App\Notifications\PaymentReminder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

#[Signature('orders:send-reminders')]
#[Description('Remind buyers whose order has a payment due')]
class SendPaymentReminders extends Command
{
    /**
     * Days after the order last changed (placed, paid, or marked ready), so each payment gets at most two reminders.
     */
    private const REMIND_AFTER_DAYS = [1, 3];

    /**
     * Counted from the saved updated_at, so no column tracks the reminders sent.
     * Orders whose transfer proof is waiting for the seller, or whose seller is suspended, are skipped.
     */
    public function handle(): void
    {
        $sent = 0;

        Order::query()
            ->active()
            ->unless(WhatsAppChannel::isOn(), fn (Builder $orders) => $orders->whereNotNull('customer_email'))
            ->whereIn('payment_status', [PaymentStatus::Unpaid, PaymentStatus::DpPaid])
            ->where(function (Builder $orders) {
                foreach (self::REMIND_AFTER_DAYS as $days) {
                    $orders->orWhere(fn (Builder $changed) => $changed
                        ->where('updated_at', '>=', today()->subDays($days))
                        ->where('updated_at', '<', today()->subDays($days - 1)));
                }
            })
            ->whereHas('batch', fn (Builder $batches) => $batches->whereIn('status', [BatchStatus::Open, BatchStatus::Closed, BatchStatus::Fulfilling]))
            ->whereHas('batch.store.user', fn (Builder $users) => $users->whereNull('suspended_at'))
            ->whereDoesntHave('payments', fn (Builder $payments) => $payments
                ->where('status', PaymentAttemptStatus::Pending))
            ->with('batch.store.user')
            ->lazyById()
            ->each(function (Order $order) use (&$sent) {
                // Added only once a day, so running the command again does not remind the same buyers twice.
                if ($order->duePayment() !== null && Cache::add('reminded:'.$order->id.':'.today()->toDateString(), true, now()->addDay())) {
                    $order->notify(new PaymentReminder);
                    $sent++;
                }
            });

        $this->components->info(trans_choice('{0} No payment reminders to send.|{1} Sent 1 payment reminder.|[2,*] Sent :count payment reminders.', $sent));
    }
}
