<?php

namespace App\Services;

use App\Models\Payment;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class Midtrans
{
    /**
     * Without both sandbox keys, buyers can only pay by manual transfer.
     */
    public function enabled(): bool
    {
        return filled(config('services.midtrans.server_key')) && filled(config('services.midtrans.client_key'));
    }

    /**
     * Notifications carry a SHA-512 of the order id, status code, gross amount, and server key.
     */
    public function hasValidSignature(Request $request): bool
    {
        $serverKey = (string) config('services.midtrans.server_key');

        if ($serverKey === '') {
            return false;
        }

        $expected = hash('sha512', $request->string('order_id')->value()
            .$request->string('status_code')->value()
            .$request->string('gross_amount')->value()
            .$serverKey);

        return hash_equals($expected, $request->string('signature_key')->value());
    }

    /**
     * Midtrans rejects a total that differs from the item lines, so one line carries the whole amount.
     */
    public function snapToken(Payment $payment, string $finishUrl): string
    {
        $token = $this->client()
            ->post(config('services.midtrans.snap_url').'/snap/v1/transactions', [
                'transaction_details' => [
                    'order_id' => $payment->gateway_order_id,
                    'gross_amount' => $payment->amount,
                ],
                'item_details' => [[
                    'id' => $payment->type->value,
                    'price' => $payment->amount,
                    'quantity' => 1,
                    'name' => __(':payment for order :code', ['payment' => $payment->type->label(), 'code' => $payment->order->code]),
                ]],
                'callbacks' => ['finish' => $finishUrl],
            ])
            ->throw()
            ->json('token');

        if (! is_string($token) || $token === '') {
            throw new RuntimeException('Midtrans returned no Snap token.');
        }

        return $token;
    }

    /**
     * Returns null while the buyer has not chosen a payment method on the Snap page.
     *
     * @param  int  $timeout  seconds for the whole request, connecting included
     * @return array<string, mixed>|null
     */
    public function status(string $gatewayOrderId, int $timeout = 15): ?array
    {
        $response = $this->client($timeout)->get(config('services.midtrans.api_url')."/v2/{$gatewayOrderId}/status");

        if ($response->notFound() || $response->json('status_code') === '404') {
            return null;
        }

        return $response->throw()->json();
    }

    public function sync(Payment $payment, int $timeout = 15): void
    {
        $status = $this->status((string) $payment->gateway_order_id, $timeout);

        if ($status !== null) {
            $payment->applyGatewayStatus($status);
        }
    }

    private function client(int $timeout = 15): PendingRequest
    {
        return Http::withBasicAuth((string) config('services.midtrans.server_key'), '')
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout($timeout);
    }
}
