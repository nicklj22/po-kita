<?php

namespace App\Models;

use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentChannel;
use App\Enums\PaymentType;
use Carbon\CarbonImmutable;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * @property int $id
 * @property int $order_id
 * @property PaymentType $type
 * @property PaymentChannel $method
 * @property int $amount
 * @property PaymentAttemptStatus $status
 * @property string|null $gateway_order_id
 * @property string|null $snap_token
 * @property string|null $proof_path
 * @property string|null $rejection_reason
 * @property array<string, mixed>|null $gateway_payload
 * @property int|null $verified_by
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['type', 'method', 'gateway_order_id', 'proof_path'])]
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => PaymentAttemptStatus::Pending->value,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => PaymentType::class,
            'method' => PaymentChannel::class,
            'amount' => 'integer',
            'status' => PaymentAttemptStatus::class,
            'gateway_payload' => 'array',
            'paid_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * Confirms a manual transfer the seller has checked.
     *
     * @return bool false when the proof was already approved or rejected, for example in another tab
     */
    public function approve(User $seller): bool
    {
        $this->verified_by = $seller->id;

        return $this->order->recordPayment($this);
    }

    /**
     * @return bool false when the proof was already approved or rejected, for example in another tab
     */
    public function reject(User $seller, string $reason): bool
    {
        return DB::transaction(function () use ($seller, $reason) {
            if (self::query()->lockForUpdate()->findOrFail($this->id)->status !== PaymentAttemptStatus::Pending) {
                return false;
            }

            $this->status = PaymentAttemptStatus::Rejected;
            $this->rejection_reason = $reason;
            $this->verified_by = $seller->id;
            $this->save();

            return true;
        });
    }

    /**
     * Only a pending attempt fails, so a payment confirmed meanwhile stays paid.
     */
    public function markFailed(): void
    {
        DB::transaction(function () {
            if (self::query()->lockForUpdate()->findOrFail($this->id)->status !== PaymentAttemptStatus::Pending) {
                return;
            }

            $this->status = PaymentAttemptStatus::Failed;
            $this->save();
        });
    }

    /**
     * Applies a transaction status from Midtrans's Get Status API, with the order and payment rows locked.
     * Only a pending attempt changes, so repeated or out-of-order notifications are ignored.
     *
     * @param  array<string, mixed>  $status
     */
    public function applyGatewayStatus(array $status): void
    {
        if (($status['order_id'] ?? null) !== $this->gateway_order_id) {
            return;
        }

        $transaction = $status['transaction_status'] ?? null;
        $paid = $transaction === 'settlement' || ($transaction === 'capture' && ($status['fraud_status'] ?? null) === 'accept');
        $failed = in_array($transaction, ['deny', 'cancel', 'expire', 'failure'], true);

        DB::transaction(function () use ($status, $paid, $failed) {
            $order = Order::query()->lockForUpdate()->findOrFail($this->order_id);
            $payment = self::query()->lockForUpdate()->findOrFail($this->id);

            if ($payment->status !== PaymentAttemptStatus::Pending) {
                return;
            }

            $grossAmount = $status['gross_amount'] ?? null;

            if ($paid && ! (is_numeric($grossAmount) && (float) $grossAmount === (float) $payment->amount)) {
                Log::warning('Midtrans reported a different amount, so the payment was not marked paid.', [
                    'payment_id' => $payment->id,
                    'gross_amount' => $grossAmount,
                ]);

                $paid = false;
            }

            $payment->gateway_payload = $status;

            if ($failed) {
                $payment->status = PaymentAttemptStatus::Failed;
            }

            $payment->save();

            if ($paid) {
                $order->recordPayment($payment);
            }
        });

        $this->refresh();
    }
}
