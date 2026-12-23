<?php

namespace App\Notifications;

use App\Jobs\Middleware\KeepChangeWhenEmailFails;
use App\Models\Order;
use App\Notifications\Channels\WhatsAppChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * An email to the buyer, who has no account, so the order is the notifiable. Without an address there is no email.
 * When a WhatsApp gateway is set up, the buyer also gets the news there, with or without an email.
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
        return array_values(array_filter([
            $notifiable->customer_email === null ? null : 'mail',
            WhatsAppChannel::reaches($notifiable) ? WhatsAppChannel::class : null,
        ]));
    }

    /**
     * WhatsApp messages skip the queue worker: the channel sends all messages of a request together, after the page is done.
     *
     * @return array<string, string>
     */
    public function viaConnections(): array
    {
        return [WhatsAppChannel::class => 'sync'];
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new KeepChangeWhenEmailFails];
    }

    abstract public function toMail(Order $notifiable): MailMessage;

    /**
     * A short text that names the store and the order, and ends with the order link.
     */
    abstract public function toWhatsApp(Order $notifiable): string;

    protected function message(Order $order): MailMessage
    {
        return (new MailMessage)->greeting(__('Hi :name,', ['name' => $order->customer_name]));
    }

    protected function trackingUrl(Order $order): string
    {
        return URL::signedRoute('orders.track', $order);
    }
}
