<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_access_grants', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 26)->unique('uq_sag_uuid');
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('target_user_id');
            $table->unsignedBigInteger('granted_by')->nullable();
            $table->string('status', 32);
            $table->string('reason', 500);
            $table->dateTime('requested_at')->nullable();
            $table->dateTime('granted_at')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->datetimes();

            $table->index(['organization_id', 'status'], 'ix_sag_org_status');
            $table->foreign('organization_id', 'fk_sag_org')
                ->references('id')
                ->on('organizations')
                ->restrictOnDelete();
            $table->foreign('requested_by', 'fk_sag_reqby')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'target_user_id'], 'fk_sag_target')
                ->references(['organization_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'granted_by'], 'fk_sag_grnby')
                ->references(['organization_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_access_grants');
    }
};
