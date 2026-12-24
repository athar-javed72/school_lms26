<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Partition-ready [L] log table without foreign keys (DEC-48; 6 months retention per D07 7.50).
        Schema::create('notification_delivery_attempts', function (Blueprint $table): void {
            $table->unsignedBigInteger('id', true);
            $table->unsignedBigInteger('notification_dispatch_id');
            $table->unsignedBigInteger('organization_id');
            $table->unsignedTinyInteger('attempt_no');
            $table->unsignedBigInteger('notification_provider_id')->nullable();
            $table->json('request_summary');
            $table->string('response_code', 20)->nullable();
            $table->text('response_body')->nullable();
            $table->string('status', 32);
            $table->string('error', 500)->nullable();
            $table->dateTime('created_at', 3);

            $table->primary(['id', 'created_at']);
            $table->index(['notification_dispatch_id'], 'ix_nda_dispatch');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_delivery_attempts');
    }
};
