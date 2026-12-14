<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_step_assignees', function (Blueprint $table): void {
            $table->tenantChildColumns('asa');
            $table->unsignedBigInteger('approval_request_step_id');
            $table->unsignedBigInteger('user_id');
            $table->string('status', 32);
            $table->unsignedBigInteger('via_delegation_id')->nullable();

            $table->unique(['approval_request_step_id', 'user_id'], 'uq_asa');
            $table->index(['organization_id', 'user_id', 'status'], 'ix_asa_inbox');
            $table->tenantForeign('approval_request_step_id', 'approval_request_steps', 'asa', 'ars');
            $table->tenantForeign('user_id', 'users', 'asa', 'user');
            $table->tenantForeign('via_delegation_id', 'approval_delegations', 'asa', 'adl');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_step_assignees');
    }
};
