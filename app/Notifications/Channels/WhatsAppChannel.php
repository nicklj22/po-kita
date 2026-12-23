<?php

namespace App\Notifications\Channels;

use App\Models\Order;
use App\Notifications\BuyerNotification;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

use function Illuminate\Support\defer;

/**
 * Sends buyer notifications on WhatsApp through the Fonnte gateway (docs.fonnte.com/api-send-message).
 * It is off until a token is set.
 */
class WhatsAppChannel
{
    /**
     * Seconds the gateway waits between two messages, because WhatsApp blocks numbers that send many at once.
     */
    private const PAUSE = '5-10';

    /**
     * @var list<array{order: string, target: string, message: string}>
     */
    private array $waiting = [];

    public static function isOn(): bool
    {
        return filled(config('services.fonnte.token'));
    }

    /**
     * The demo orders have numbers that are too long, so nothing is ever sent for them.
     */
    public static function reaches(Order $order): bool
    {
        return self::isOn() && preg_match(Order::WHATSAPP_NUMBER, $order->customer_whatsapp) === 1;
    }

    /**
     * Only collects the message. Everything one request or command collected goes out in one call after it is
     * done, so the seller never waits for the gateway, not even after moving 100 orders.
     */
    public function send(Order $notifiable, BuyerNotification $notification): void
    {
        $this->waiting[] = [
            'order' => $notifiable->code,
            'target' => $notifiable->customer_whatsapp,
            'message' => $notification->toWhatsApp($notifiable),
        ];

        // The change is saved by now, so its message also goes out when the page itself ends in an error.
        defer($this->sendWaiting(...), 'whatsapp', always: true);
    }

    /**
     * A failure is only logged. It is not tried again, because after a timeout the gateway may have sent the messages already.
     */
    private function sendWaiting(): void
    {
        $messages = array_splice($this->waiting, 0);

        try {
            $response = Http::withHeaders(['Authorization' => config('services.fonnte.token')])
                ->connectTimeout(3)
                ->timeout(10)
                ->asMultipart()
                ->post(config('services.fonnte.url'), ['data' => json_encode(array_map(fn (array $message) => [
                    'target' => $message['target'],
                    'message' => $message['message'],
                    'delay' => self::PAUSE,
                    // Otherwise the gateway opens the buyer's private order link to make a preview of it.
                    'preview' => false,
                ], $messages))]);
        } catch (ConnectionException) {
            $this->logFailure($messages, 'no answer');

            return;
        }

        // Refusals also come with HTTP 200, and some of them say "Status" instead of "status".
        if ($response->json('status') !== true) {
            $reason = $response->json('reason');
            $this->logFailure($messages, is_string($reason) ? (string) preg_replace('/\d{5,}/', '...', $reason) : 'HTTP '.$response->status());
        }
    }

    /**
     * Names the orders only: the log must not hold phone numbers, texts with order links, or the token.
     *
     * @param  list<array{order: string, target: string, message: string}>  $messages
     */
    private function logFailure(array $messages, string $reason): void
    {
        Log::warning('WhatsApp messages to buyers were not sent.', ['orders' => array_column($messages, 'order'), 'reason' => $reason]);
    }
}
