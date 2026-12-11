<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('v2_server_latency_reports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('server_id')->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedInteger('delay_ms')->nullable();
            $table->string('status', 16)->index();
            $table->unsignedInteger('tested_at');
            $table->unsignedInteger('created_at');
            $table->unsignedInteger('updated_at');
        });

        Schema::create('v2_server_latency_latest', function (Blueprint $table) {
            $table->unsignedBigInteger('server_id')->primary();
            $table->unsignedInteger('delay_ms')->nullable();
            $table->string('status', 16)->index();
            $table->unsignedInteger('tested_at')->nullable();
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->unsignedBigInteger('last_reported_by')->nullable();
            $table->unsignedInteger('auto_removed_at')->nullable();
            $table->string('auto_removed_reason', 255)->nullable();
            $table->text('removed_group_ids')->nullable();
            $table->unsignedInteger('created_at');
            $table->unsignedInteger('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('v2_server_latency_latest');
        Schema::dropIfExists('v2_server_latency_reports');
    }
};
