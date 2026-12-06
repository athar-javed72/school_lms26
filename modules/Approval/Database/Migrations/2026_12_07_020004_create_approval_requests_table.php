<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_requests', function (Blueprint $table): void {
            $table->tenantColumns('arq');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('request_no', 30);
            $table->string('request_type', 60);
            $table->unsignedBigInteger('approval_workflow_id');
            $table->unsignedSmallInteger('workflow_version');
            $table->unsignedBigInteger('requester_user_id');
            $table->string('subject_type', 40)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('subject_version', 40)->nullable();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->json('payload');
            $table->string('status', 32);
            $table->unsignedTinyInteger('current_step_order')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->dateTime('applied_at')->nullable();
            $table->dateTime('withdrawn_at')->nullable();
            $table->text('apply_error')->nullable();

            $table->unique(['organization_id', 'request_no'], 'uq_arq_no');
            $table->index(['organization_id', 'branch_id', 'status'], 'ix_arq_status');
            $table->index(['organization_id', 'requester_user_id', 'status'], 'ix_arq_requester');
            $table->index(['organization_id', 'subject_type', 'subject_id'], 'ix_arq_subject');
            $table->index(['organization_id', 'request_type', 'status'], 'ix_arq_type');
            $table->tenantForeign('branch_id', 'branches', 'arq', 'branch');
            $table->tenantForeign('approval_workflow_id', 'approval_workflows', 'arq', 'awf');
            $table->tenantForeign('requester_user_id', 'users', 'arq', 'requester');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_requests');
    }
};
