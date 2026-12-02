<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('idempotency_keys', function (Blueprint $table): void {
            $table->tenantChildColumns('idk');
            $table->unsignedBigInteger('user_id');
            $table->string('idempotency_key', 100);
            $table->string('route_name', 150);
            $table->char('request_hash', 64);
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->string('response_ref_type', 40)->nullable();
            $table->unsignedBigInteger('response_ref_id')->nullable();
            $table->dateTime('expires_at');

            $table->unique(['organization_id', 'user_id', 'idempotency_key'], 'uq_idk_key');
            $table->index('expires_at', 'ix_idk_expires');
            $table->tenantForeign('user_id', 'users', 'idk', 'user');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
    }
};
