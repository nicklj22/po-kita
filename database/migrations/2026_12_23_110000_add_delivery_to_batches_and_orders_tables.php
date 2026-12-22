<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An empty fee means the seller has not set it yet. Orders from before get 0, because their totals were final.
     */
    public function up(): void
    {
        Schema::table('batches', function (Blueprint $table) {
            $table->boolean('allow_shipping')->default(true);
            $table->unsignedInteger('flat_shipping_fee')->nullable();
            $table->boolean('allow_pickup')->default(false);
            $table->string('pickup_location')->nullable();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('delivery_method')->default('shipping');
            $table->unsignedInteger('shipping_fee')->nullable()->default(0);
            $table->text('shipping_address')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('orders')->whereNull('shipping_address')->update(['shipping_address' => '']);

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['delivery_method', 'shipping_fee']);
            $table->text('shipping_address')->nullable(false)->change();
        });

        Schema::table('batches', function (Blueprint $table) {
            $table->dropColumn(['allow_shipping', 'flat_shipping_fee', 'allow_pickup', 'pickup_location']);
        });
    }
};
