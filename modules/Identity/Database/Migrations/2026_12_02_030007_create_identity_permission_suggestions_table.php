<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('identity_permission_suggestions', function (Blueprint $table): void {
            $table->tenantColumns('ips');
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('permission_id');
            $table->dateTime('dismissed_at')->nullable();

            $table->unique(['organization_id', 'role_id', 'permission_id'], 'uq_ips');
            $table->tenantForeign('role_id', 'roles', 'ips', 'role');
            $table->foreign('permission_id', 'fk_ips_permission')
                ->references('id')
                ->on('permissions')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('identity_permission_suggestions');
    }
};
