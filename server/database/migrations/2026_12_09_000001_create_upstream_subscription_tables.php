<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('v2_upstream_subscription', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('url_encrypted');
            $table->string('user_agent')->nullable();
            $table->json('group_ids')->nullable();
            $table->json('route_ids')->nullable();
            $table->json('tags')->nullable();
            $table->decimal('rate', 8, 2)->default(1);
            $table->boolean('show')->default(true);
            $table->boolean('enabled')->default(true);
            $table->unsignedInteger('sync_interval_minutes')->nullable();
            $table->timestamp('last_sync_at')->nullable();
            $table->string('last_status')->nullable();
            $table->text('last_error')->nullable();
            $table->unsignedInteger('node_count')->default(0);
            $table->timestamps();
        });

        Schema::table('v2_server', function (Blueprint $table) {
            $table->unsignedBigInteger('upstream_subscription_id')->nullable()->index();
            $table->string('upstream_fingerprint', 64)->nullable();
            $table->text('upstream_credential')->nullable();
            $table->unique(
                ['upstream_subscription_id', 'upstream_fingerprint'],
                'v2_server_upstream_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('v2_server', function (Blueprint $table) {
            $table->dropUnique('v2_server_upstream_unique');
            $table->dropColumn([
                'upstream_subscription_id',
                'upstream_fingerprint',
                'upstream_credential',
            ]);
        });

        Schema::dropIfExists('v2_upstream_subscription');
    }
};
