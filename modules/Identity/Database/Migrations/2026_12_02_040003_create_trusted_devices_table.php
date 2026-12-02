<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trusted_devices', function (Blueprint $table): void {
            $table->id();
            $table->publicUlid('tdv');
            $table->unsignedBigInteger('organization_id')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->string('device_name', 100);
            $table->char('fingerprint_hash', 64);
            $table->string('platform', 50)->nullable();
            $table->dateTime('registered_at');
            $table->dateTime('last_used_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->unsignedBigInteger('revoked_by')->nullable();
            $table->datetimes();

            $table->unique(['organization_id', 'id'], 'uq_tdv_org_id');
            $table->unique(['organization_id', 'user_id', 'fingerprint_hash'], 'uq_tdv');
            $table->foreign('organization_id', 'fk_tdv_org')
                ->references('id')
                ->on('organizations')
                ->restrictOnDelete();
            $table->foreign('user_id', 'fk_tdv_user')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
            $table->foreign('revoked_by', 'fk_tdv_revby')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trusted_devices');
    }
};
