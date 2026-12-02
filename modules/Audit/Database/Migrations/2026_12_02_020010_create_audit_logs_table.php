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
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->unsignedBigInteger('id', true);
            $table->unsignedBigInteger('organization_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('impersonator_user_id')->nullable();
            $table->string('action', 100);
            $table->string('module', 40);
            $table->string('auditable_type', 40)->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->char('auditable_uuid', 26)->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('reason', 500)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->char('correlation_id', 26)->nullable();
            $table->dateTime('created_at', 3);

            $table->primary(['id', 'created_at']);
            $table->index(['organization_id', 'auditable_type', 'auditable_id', 'created_at'], 'ix_aud_record');
            $table->index(['organization_id', 'user_id', 'created_at'], 'ix_aud_user');
            $table->index(['organization_id', 'action', 'created_at'], 'ix_aud_action');
            $table->index('correlation_id', 'ix_aud_corr');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
