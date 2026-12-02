<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_permission_overrides', function (Blueprint $table): void {
            $table->tenantColumns('upo');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('permission_id');
            $table->string('effect', 10);
            $table->string('scope_type', 20);
            $table->unsignedBigInteger('scope_id')->nullable();
            $table->string('visibility', 20)->nullable();
            $table->string('reason', 255);
            $table->dateTime('expires_at')->nullable();
            $table->unsignedBigInteger('granted_by');
            $table->dateTime('revoked_at')->nullable();
            $table->unsignedBigInteger('revoked_by')->nullable();

            $table->tenantForeign('user_id', 'users', 'upo', 'user');
            $table->foreign('permission_id', 'fk_upo_permission')
                ->references('id')
                ->on('permissions')
                ->restrictOnDelete();
            $table->tenantForeign('granted_by', 'users', 'upo', 'grntby');
            $table->tenantForeign('revoked_by', 'users', 'upo', 'rvkby');

            $table->index(['organization_id', 'user_id', 'expires_at'], 'ix_upo_user');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_permission_overrides');
    }
};
