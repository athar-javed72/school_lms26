<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Partition-ready [L] log table (partitioning switches on in PH-09 per D07 7.50).
        Schema::create('login_events', function (Blueprint $table): void {
            $table->unsignedBigInteger('id', true);
            $table->unsignedBigInteger('organization_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('identifier_masked', 100);
            $table->string('event', 32);
            $table->string('portal', 20)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->dateTime('created_at', 3);

            $table->primary(['id', 'created_at']);
            $table->index(['organization_id', 'user_id', 'created_at'], 'ix_lge_user');
            $table->index(['organization_id', 'event', 'created_at'], 'ix_lge_event');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_events');
    }
};
