<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_permissions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organization_id')->nullable();
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('permission_id');
            $table->string('visibility', 20)->nullable();
            $table->datetimes();

            $table->unique(['role_id', 'permission_id'], 'uq_rpm');
            $table->index('organization_id', 'ix_rpm_org');
            $table->foreign('organization_id', 'fk_rpm_org')
                ->references('id')
                ->on('organizations')
                ->restrictOnDelete();
            $table->foreign('role_id', 'fk_rpm_role')
                ->references('id')
                ->on('roles')
                ->restrictOnDelete();
            $table->foreign('permission_id', 'fk_rpm_permission')
                ->references('id')
                ->on('permissions')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_permissions');
    }
};
