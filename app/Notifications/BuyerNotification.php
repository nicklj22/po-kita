<?php

namespace App\Notifications;

use App\Jobs\Middleware\KeepChangeWhenEmailFails;
use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * An email to the buyer, who has no account, so the order is the notifiable. Nothing is sent without an email.
 * It is queued after the surrounding transaction commits, so a change that rolls back sends nothing.
 */
abstract class BuyerNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(Order $notifiable): array
    {
        return $notifiable->customer_email === null ? [] : ['mail'];
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new KeepChangeWhenEmailFails];
    }

    abstract public function toMail(Order $notifiable): MailMessage;

    protected function message(Order $order): MailMessage
    {
        return (new MailMessage)->greeting(__('Hi :name,', ['name' => $order->customer_name]));
    }

    protected function trackingUrl(Order $order): string
    {
        return URL::signedRoute('orders.track', $order);
    }
}
