<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('v2_ai_channel', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('provider', 64)->index();
            $table->string('base_url');
            // 上游密钥用 Laravel Crypt 加密存储，接口永不回显明文
            $table->text('key_encrypted')->nullable();
            $table->boolean('key_configured')->default(false);
            $table->boolean('enabled')->default(true)->index();
            $table->boolean('is_default')->default(false)->index();
            $table->integer('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('v2_ai_redeem_code', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->unsignedInteger('amount_cents'); // 面额（人民币分）
            $table->string('status', 16)->default('active')->index(); // active / redeemed / void
            $table->unsignedBigInteger('used_by')->nullable()->index();
            $table->unsignedInteger('used_at')->nullable();
            $table->unsignedInteger('expires_at')->nullable();
            $table->string('batch', 32)->nullable()->index();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::table('v2_ai_model', function (Blueprint $table) {
            $table->unsignedBigInteger('channel_id')->nullable()->index()->after('provider');
        });
    }

    public function down(): void
    {
        Schema::table('v2_ai_model', function (Blueprint $table) {
            $table->dropColumn('channel_id');
        });
        Schema::dropIfExists('v2_ai_redeem_code');
        Schema::dropIfExists('v2_ai_channel');
    }
};
