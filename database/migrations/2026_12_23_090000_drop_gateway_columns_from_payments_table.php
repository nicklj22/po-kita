<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every payment is now a transfer the seller checks. A gateway attempt that never finished can no longer
     * be paid, so it is failed instead of waiting on the Payments page. Received payments stay as they are.
     */
    public function up(): void
    {
        DB::table('payments')->where('method', 'midtrans')->where('status', 'pending')->update(['status' => 'failed']);

        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['gateway_order_id']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn(['method', 'gateway_order_id', 'snap_token', 'gateway_payload']);
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('method')->default('manual');
            $table->string('gateway_order_id', 50)->nullable()->unique();
            $table->string('snap_token')->nullable();
            $table->json('gateway_payload')->nullable();
        });
    }
};
