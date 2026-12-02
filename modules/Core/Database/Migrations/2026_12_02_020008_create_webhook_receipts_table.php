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
        Schema::create('webhook_receipts', function (Blueprint $table): void {
            $table->unsignedBigInteger('id', true);
            $table->unsignedBigInteger('organization_id')->nullable();
            $table->keyColumn('organization_id', 'organization_key');
            $table->string('provider', 40);
            $table->string('endpoint', 150);
            $table->string('external_id', 150)->nullable();
            $table->string('device_serial', 60)->nullable();
            $table->json('headers');
            $table->longText('payload');
            $table->boolean('signature_valid')->nullable();
            $table->string('status', 32)->default('received');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->dateTime('processed_at')->nullable();
            $table->text('error')->nullable();
            $table->dateTime('created_at', 3);

            $table->primary(['id', 'created_at']);
            $table->index(['provider', 'organization_key', 'external_id'], 'ix_whr_dedupe');
            $table->index(['status', 'created_at'], 'ix_whr_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_receipts');
    }
};
