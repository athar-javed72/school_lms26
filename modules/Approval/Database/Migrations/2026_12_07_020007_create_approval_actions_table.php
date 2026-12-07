<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_actions', function (Blueprint $table): void {
            $table->tenantChildColumns('aac');
            $table->unsignedBigInteger('approval_request_id');
            $table->unsignedBigInteger('approval_request_step_id')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('on_behalf_of_user_id')->nullable();
            $table->string('action', 32);
            $table->text('comment')->nullable();

            $table->index(
                ['organization_id', 'approval_request_id', 'created_at'],
                'ix_aac_req',
            );
            $table->tenantForeign('approval_request_id', 'approval_requests', 'aac', 'arq');
            $table->tenantForeign('approval_request_step_id', 'approval_request_steps', 'aac', 'ars');
            $table->tenantForeign('user_id', 'users', 'aac', 'user');
            $table->tenantForeign('on_behalf_of_user_id', 'users', 'aac', 'behalf');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_actions');
    }
};
