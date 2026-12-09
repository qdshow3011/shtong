<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('v2_server')) {
            Schema::table('v2_server', function (Blueprint $table) {
                if (!Schema::hasColumn('v2_server', 'region')) {
                    $table->string('region', 64)->nullable();
                }
                if (!Schema::hasColumn('v2_server', 'maintenance')) {
                    $table->boolean('maintenance')->default(false);
                }
            });
        }

        if (!Schema::hasTable('v2_user_device')) {
            Schema::create('v2_user_device', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('device_id', 128);
                $table->string('name', 100)->nullable();
                $table->string('platform', 32)->nullable();
                $table->string('app_version', 32)->nullable();
                // Sanctum token bound at registration; kicking the device revokes it.
                $table->unsignedBigInteger('token_id')->nullable();
                $table->integer('last_seen_at')->nullable();
                $table->integer('created_at')->nullable();
                $table->integer('updated_at')->nullable();
                $table->unique(['user_id', 'device_id'], 'v2_user_device_user_device_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('v2_user_device');

        if (Schema::hasTable('v2_server')) {
            Schema::table('v2_server', function (Blueprint $table) {
                $columns = [];
                if (Schema::hasColumn('v2_server', 'region')) {
                    $columns[] = 'region';
                }
                if (Schema::hasColumn('v2_server', 'maintenance')) {
                    $columns[] = 'maintenance';
                }
                if ($columns) {
                    $table->dropColumn($columns);
                }
            });
        }
    }
};
