<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('login_records', function (Blueprint $table) {
            $table->string('email')->nullable();
        });

        DB::table('users')->select(['id', 'email'])->orderBy('id')->each(
            fn (object $user) => DB::table('login_records')->where('user_id', $user->id)->update(['email' => $user->email]),
        );

        Schema::table('login_records', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });

        Schema::table('login_records', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        DB::table('login_records')->whereNull('user_id')->delete();

        Schema::table('login_records', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });

        Schema::table('login_records', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable(false)->change();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->dropColumn('email');
        });
    }
};
