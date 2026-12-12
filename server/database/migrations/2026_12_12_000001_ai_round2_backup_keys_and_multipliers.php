<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // (b) 渠道备用密钥池：Crypt 加密的 JSON 数组，最多 5 把；只存密文，接口永不回显
        Schema::table('v2_ai_channel', function (Blueprint $table) {
            $table->text('backup_keys_encrypted')->nullable();
        });

        // (c) 模型计费倍率：按 token 单价再乘倍率结算，默认 1.0（不改价）
        Schema::table('v2_ai_model', function (Blueprint $table) {
            $table->decimal('prompt_multiplier', 8, 4)->default('1.0000');
            $table->decimal('completion_multiplier', 8, 4)->default('1.0000');
        });
    }

    public function down(): void
    {
        Schema::table('v2_ai_model', function (Blueprint $table) {
            $table->dropColumn(['prompt_multiplier', 'completion_multiplier']);
        });
        Schema::table('v2_ai_channel', function (Blueprint $table) {
            $table->dropColumn('backup_keys_encrypted');
        });
    }
};
