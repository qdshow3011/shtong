<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        if (!Schema::hasTable('v2_recharge_order')) {
            Schema::create('v2_recharge_order', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('trade_no', 64)->unique();
                $table->integer('amount');
                $table->unsignedBigInteger('payment_id')->nullable();
                $table->tinyInteger('status')->default(0);
                $table->string('callback_no', 128)->nullable();
                $table->integer('paid_at')->nullable();
                $table->integer('created_at')->nullable();
                $table->integer('updated_at')->nullable();
            });
        }
        if (!Schema::hasTable('v2_balance_log')) {
            Schema::create('v2_balance_log', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->integer('amount');
                $table->integer('balance_after');
                $table->string('type', 32)->index();
                $table->string('trade_no', 64)->nullable()->index();
                $table->string('remark', 255)->nullable();
                $table->integer('created_at')->nullable();
                $table->integer('updated_at')->nullable();
            });
        }
    }
    public function down(): void {
        Schema::dropIfExists('v2_balance_log');
        Schema::dropIfExists('v2_recharge_order');
    }
};
