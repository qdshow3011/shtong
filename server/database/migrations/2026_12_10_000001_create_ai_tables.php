<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('v2_plan', function (Blueprint $table) {
            // vpn / ai / combo / ai_addon / traffic_addon；存量套餐默认 vpn，保持兼容
            $table->string('product_type', 32)->default('vpn')->index();
            $table->string('sku', 64)->nullable()->unique();
            $table->unsignedInteger('ai_quota_cents')->default(0);
            $table->unsignedInteger('ai_key_limit')->nullable();
            $table->unsignedInteger('ai_concurrency')->nullable();
            $table->unsignedInteger('ai_rpm')->nullable();
            $table->unsignedInteger('addon_traffic_gb')->default(0);
        });

        Schema::table('v2_user', function (Blueprint $table) {
            // 流量超额包单独记账，VPN 套餐变更重写 transfer_enable 时不丢失未到期超额流量
            $table->unsignedBigInteger('addon_traffic_bytes')->default(0);
            $table->unsignedInteger('addon_traffic_expires_at')->nullable();
        });

        Schema::create('v2_ai_model', function (Blueprint $table) {
            $table->id();
            $table->string('model_id')->unique();
            $table->string('name');
            $table->string('provider', 64)->index();
            $table->string('kind', 16)->default('chat')->index(); // chat / embedding
            $table->unsignedInteger('context_length')->nullable();
            // OpenRouter 原始单价（credits/token），字符串保存避免浮点误差
            $table->string('prompt_price', 32)->nullable();
            $table->string('completion_price', 32)->nullable();
            $table->json('capabilities')->nullable();
            $table->json('endpoints')->nullable();
            $table->boolean('enabled')->default(true)->index();
            $table->integer('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('v2_ai_entitlement', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->unsignedBigInteger('plan_id')->nullable();
            // 当前周期月额度（人民币分）与已用/预留
            $table->unsignedInteger('quota_cents')->default(0);
            $table->unsignedInteger('used_cents')->default(0);
            $table->unsignedInteger('reserved_cents')->default(0);
            // 超额包额度池（保留到次月底）
            $table->unsignedInteger('addon_cents')->default(0);
            $table->unsignedInteger('addon_used_cents')->default(0);
            $table->unsignedInteger('addon_expires_at')->nullable();
            $table->unsignedInteger('period_start')->nullable();
            $table->unsignedInteger('period_end')->nullable();
            $table->unsignedInteger('cycles_remaining')->default(0);
            $table->unsignedInteger('key_limit')->nullable();
            $table->unsignedInteger('concurrency')->nullable();
            $table->unsignedInteger('rpm')->nullable();
            $table->string('status', 16)->default('active');
            $table->timestamps();
        });

        Schema::create('v2_ai_key', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('name');
            $table->string('key_hash', 64)->unique();
            $table->string('key_prefix', 16);
            $table->unsignedInteger('sub_quota_cents')->nullable();
            $table->unsignedInteger('used_cents')->default(0);
            $table->unsignedInteger('reserved_cents')->default(0);
            $table->string('used_period', 7)->nullable(); // Y-m，子额度按月重置
            $table->json('allowed_models')->nullable();
            $table->boolean('enabled')->default(true);
            $table->unsignedInteger('expires_at')->nullable();
            $table->unsignedInteger('last_used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('v2_ai_usage', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('ai_key_id')->nullable()->index();
            $table->string('model_id');
            $table->string('endpoint', 32);
            $table->unsignedInteger('prompt_tokens')->default(0);
            $table->unsignedInteger('completion_tokens')->default(0);
            $table->unsignedInteger('reasoning_tokens')->default(0);
            $table->unsignedInteger('cached_tokens')->default(0);
            $table->unsignedInteger('reserved_cents')->default(0);
            $table->unsignedInteger('cost_cents')->default(0); // 人民币分
            $table->string('status', 16)->default('reserved')->index(); // reserved/settled/released/failed
            $table->string('request_id')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('v2_ai_quota_log', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->integer('delta_cents');
            $table->string('reason', 64);
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('admin_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('v2_ai_quota_log');
        Schema::dropIfExists('v2_ai_usage');
        Schema::dropIfExists('v2_ai_key');
        Schema::dropIfExists('v2_ai_entitlement');
        Schema::dropIfExists('v2_ai_model');
        Schema::table('v2_user', function (Blueprint $table) {
            $table->dropColumn(['addon_traffic_bytes', 'addon_traffic_expires_at']);
        });
        Schema::table('v2_plan', function (Blueprint $table) {
            $table->dropColumn([
                'product_type', 'sku', 'ai_quota_cents', 'ai_key_limit',
                'ai_concurrency', 'ai_rpm', 'addon_traffic_gb',
            ]);
        });
    }
};
