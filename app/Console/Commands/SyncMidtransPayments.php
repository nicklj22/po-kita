<?php

namespace App\Console\Commands;

use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentChannel;
use App\Models\Payment;
use App\Services\Midtrans;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('payments:sync-midtrans')]
#[Description('Ask Midtrans about pending payments, for when a webhook did not arrive')]
class SyncMidtransPayments extends Command
{
    /**
     * A Snap token lasts 24 hours, so an attempt with no Midtrans transaction after a day was abandoned.
     */
    public function handle(Midtrans $midtrans): void
    {
        if (! $midtrans->enabled()) {
            $this->components->info('Midtrans is not set up, so there is nothing to check.');

            return;
        }

        $checked = 0;
        $errors = 0;

        Payment::query()
            ->where('method', PaymentChannel::Midtrans)
            ->where('status', PaymentAttemptStatus::Pending)
            ->lazyById()
            ->each(function (Payment $payment) use ($midtrans, &$checked, &$errors) {
                $checked++;

                try {
                    $status = $midtrans->status((string) $payment->gateway_order_id);
                } catch (Throwable $exception) {
                    report($exception);
                    $errors++;

                    return;
                }

                if ($status !== null) {
                    $payment->applyGatewayStatus($status);
                } elseif ($payment->created_at?->isBefore(now()->subDay())) {
                    $payment->markFailed();
                }
            });

        $this->components->info(trans_choice('{0} No pending Midtrans payments.|{1} Checked 1 pending Midtrans payment.|[2,*] Checked :count pending Midtrans payments.', $checked));

        if ($errors > 0) {
            $this->components->warn(trans_choice('{1} Midtrans could not be reached for 1 payment; it is checked again next hour.|[2,*] Midtrans could not be reached for :count payments; they are checked again next hour.', $errors));
        }
    }
}
