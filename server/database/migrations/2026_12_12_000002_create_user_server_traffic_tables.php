<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 客户端上报的“用户×节点×日”流量。
 *
 * 背景：v2_stat_server / v2_stat_user 只有节点侧 Xboard-Node 上报（push）
 * 才能写入；全站 170 个节点里只有自建的大阪-01（机器 ID 2）装了
 * Xboard-Node，其余 169 个是上游订阅导入的第三方节点（machine_id 为空），
 * 没有任何向面板上报流量的通道，节点侧上报这条路对它们根本走不通。
 * 因此按节点分摊只能由客户端上报：客户端（mihomo 内核）知道流量走了
 * 哪个出口节点，定期把“用户×节点×日累计字节数” POST 给面板。
 *
 * 两张表：
 * - v2_stat_user_server：按（用户，节点，日）汇总的 u/d，供管理后台
 *   “用量统计”按节点页与个人中心/客户端按节点分摊展示读。
 * - v2_stat_user_server_device：每台设备对（用户，节点，日）的累计
 *   高水位（high-water mark）。客户端发的是“到当前为止本设备本日
 *   在该节点累计用了多少字节”，服务端只取最大值后按设备求和——
 *   重发/重试/崩溃重启都不会重复计费，多设备各自求和不互相覆盖，
 *   离线几天后补报也按日期归位。
 *
 * 与节点上报的 v2_stat_server / v2_stat_user 完全分开建表、不合并：
 * 大阪-01 的流量节点侧已记过一次，若再把客户端上报并进去会重复计算。
 * 保留期与 ResetLog 一致（2 个月）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('v2_stat_user_server', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('server_id');
            $table->unsignedBigInteger('u')->default(0);
            $table->unsignedBigInteger('d')->default(0);
            // 当日 0 点（与 v2_stat_server / v2_stat_user 的 record_at 口径一致）
            $table->unsignedInteger('record_at');
            $table->unsignedInteger('created_at');
            $table->unsignedInteger('updated_at');
            $table->unique(['user_id', 'server_id', 'record_at'], 'uniq_stat_user_server_day');
            $table->index(['server_id', 'record_at'], 'idx_stat_user_server_server_day');
            $table->index(['record_at', 'user_id'], 'idx_stat_user_server_day_user');
        });

        Schema::create('v2_stat_user_server_device', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('server_id');
            $table->string('device_key', 64);
            $table->unsignedBigInteger('u_cum')->default(0);
            $table->unsignedBigInteger('d_cum')->default(0);
            $table->unsignedInteger('record_at');
            $table->unsignedInteger('created_at');
            $table->unsignedInteger('updated_at');
            $table->unique(['user_id', 'server_id', 'device_key', 'record_at'], 'uniq_stat_user_server_device_day');
            $table->index(['server_id', 'record_at'], 'idx_stat_user_server_device_server_day');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('v2_stat_user_server_device');
        Schema::dropIfExists('v2_stat_user_server');
    }
};
