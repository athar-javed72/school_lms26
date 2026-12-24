<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_providers', function (Blueprint $table): void {
            $table->tenantColumns('npv');
            $table->string('channel', 20);
            $table->string('driver', 40);
            $table->string('name', 100);
            $table->text('credentials');
            $table->string('sender_id', 20)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_fallback')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('rate_limit_per_minute')->nullable();
            $table->dateTime('last_tested_at')->nullable();
            $table->string('last_test_status', 32)->nullable();

            $table->index(['organization_id', 'channel', 'is_active'], 'ix_npv_channel');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_providers');
    }
};
