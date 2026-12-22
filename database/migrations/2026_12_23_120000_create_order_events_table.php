<?php

use App\Enums\OrderEventType;
use App\Enums\PaymentAttemptStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type');
            $table->unsignedInteger('amount')->nullable();
            $table->string('message')->nullable();
            $table->dateTime('created_at')->nullable();
        });

        $this->fillFromExistingOrders();
    }

    /**
     * Orders from before keep what is known about them: when they were placed, and their payments.
     */
    public function fillFromExistingOrders(): void
    {
        DB::table('orders')->select(['id', 'subtotal', 'shipping_fee', 'created_at'])->chunkById(500, function (Collection $orders) {
            $payments = DB::table('payments')->whereIn('order_id', $orders->pluck('id'))->orderBy('id')->get()->groupBy('order_id');

            DB::table('order_events')->insert($orders->flatMap(fn (stdClass $order) => [
                $this->event($order->id, OrderEventType::Placed, $order->created_at, $order->subtotal + ($order->shipping_fee ?? 0)),
                ...$payments->get($order->id, collect())->flatMap(fn (stdClass $payment) => $this->paymentEvents($payment)),
            ])->all());
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_events');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function paymentEvents(stdClass $payment): array
    {
        $sent = $payment->proof_path === null ? null : $this->event($payment->order_id, OrderEventType::ProofSent, $payment->created_at, $payment->amount);

        $decided = match (PaymentAttemptStatus::from($payment->status)) {
            PaymentAttemptStatus::Paid => $this->event($payment->order_id, OrderEventType::PaymentReceived, $payment->paid_at ?? $payment->updated_at, $payment->amount, $payment->verified_by),
            PaymentAttemptStatus::Rejected => $this->event($payment->order_id, OrderEventType::ProofRejected, $payment->updated_at, $payment->amount, $payment->verified_by, $payment->rejection_reason),
            default => null,
        };

        return array_values(array_filter([$sent, $decided]));
    }

    /**
     * @return array<string, mixed>
     */
    private function event(int $orderId, OrderEventType $type, ?string $when, int $amount, ?int $userId = null, ?string $message = null): array
    {
        return ['order_id' => $orderId, 'user_id' => $userId, 'type' => $type->value, 'amount' => $amount, 'message' => $message, 'created_at' => $when];
    }
};
