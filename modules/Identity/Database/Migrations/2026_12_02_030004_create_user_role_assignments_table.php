<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_role_assignments', function (Blueprint $table): void {
            $table->tenantColumns('ura');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('role_id');
            $table->string('scope_type', 20);
            $table->unsignedBigInteger('scope_id')->nullable();
            $table->string('visibility', 20)->nullable();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->unsignedBigInteger('assigned_by');
            $table->string('reason', 255)->nullable();

            $table->tenantForeign('user_id', 'users', 'ura', 'user');
            $table->tenantForeign('role_id', 'roles', 'ura', 'role');
            $table->tenantForeign('assigned_by', 'users', 'ura', 'asgnby');

            $table->index(['organization_id', 'user_id', 'ends_on'], 'ix_ura_user');
            $table->index(['organization_id', 'role_id'], 'ix_ura_role');
            $table->index(['organization_id', 'scope_type', 'scope_id'], 'ix_ura_scope');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_role_assignments');
    }
};
