<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Empty means no deadline, so batches and orders from before keep working as they did.
     */
    public function up(): void
    {
        Schema::table('batches', function (Blueprint $table) {
            $table->unsignedInteger('payment_window_hours')->nullable();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dateTime('payment_due_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('batches', function (Blueprint $table) {
            $table->dropColumn('payment_window_hours');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('payment_due_at');
        });
    }
};
