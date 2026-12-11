<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 来源：client = 客户端批量测速上报，manual = 管理员在后台手动测试。
        // 旧数据一律视为 client。detail 存探针结论（如 TLS 握手失败），客户端上报为空。
        Schema::table('v2_server_latency_reports', function (Blueprint $table) {
            $table->string('source', 16)->default('client')->after('status');
            $table->string('detail', 255)->nullable()->after('source');
        });

        Schema::table('v2_server_latency_latest', function (Blueprint $table) {
            $table->string('source', 16)->default('client')->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('v2_server_latency_reports', function (Blueprint $table) {
            $table->dropColumn(['source', 'detail']);
        });

        Schema::table('v2_server_latency_latest', function (Blueprint $table) {
            $table->dropColumn('source');
        });
    }
};
