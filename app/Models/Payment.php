<?php

namespace App\Models;

use App\Enums\OrderEventType;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentType;
use Carbon\CarbonImmutable;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property int $order_id
 * @property PaymentType $type
 * @property int $amount
 * @property PaymentAttemptStatus $status
 * @property string|null $proof_path
 * @property string|null $rejection_reason
 * @property int|null $verified_by
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['type', 'proof_path'])]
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
            'amount' => 'integer',
            'status' => PaymentAttemptStatus::class,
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
     * Confirms a transfer the seller has checked.
     *
     * @return bool false when the proof was already approved or rejected, for example in another tab
     */
    public function approve(User $seller): bool
    {
        $this->verified_by = $seller->id;

        return $this->order->recordPayment($this);
    }

    /**
     * Locks the order first, the same order as recordPayment(), and gives the buyer time to send a new proof.
     *
     * @return bool false when the proof was already approved or rejected, for example in another tab
     */
    public function reject(User $seller, string $reason): bool
    {
        return DB::transaction(function () use ($seller, $reason) {
            $order = Order::query()->lockForUpdate()->findOrFail($this->order_id);

            if (self::query()->lockForUpdate()->findOrFail($this->id)->status !== PaymentAttemptStatus::Pending) {
                return false;
            }

            $this->status = PaymentAttemptStatus::Rejected;
            $this->rejection_reason = $reason;
            $this->verified_by = $seller->id;
            $this->save();
            $order->logEvent(OrderEventType::ProofRejected, $this->amount, $reason, $seller->id);

            $order->restartPaymentWindow();

            return true;
        });
    }
}
