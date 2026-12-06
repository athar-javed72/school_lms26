<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_delegations', function (Blueprint $table): void {
            $table->tenantColumns('adl');
            $table->unsignedBigInteger('delegator_user_id');
            $table->unsignedBigInteger('delegate_user_id');
            $table->json('request_types')->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('reason', 255);
            $table->dateTime('revoked_at')->nullable();

            $table->tenantForeign('delegator_user_id', 'users', 'adl', 'delegator');
            $table->tenantForeign('delegate_user_id', 'users', 'adl', 'delegate');
            $table->index(
                ['organization_id', 'delegator_user_id', 'ends_on'],
                'ix_adl_delegator',
            );
            $table->index(
                ['organization_id', 'delegate_user_id', 'ends_on'],
                'ix_adl_delegate',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_delegations');
    }
};
