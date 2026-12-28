<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('issued_documents', function (Blueprint $table): void {
            $table->tenantColumns('isd');
            $table->branchColumns('isd');
            $table->string('document_type', 60);
            $table->unsignedBigInteger('document_template_id');
            $table->tenantForeign('document_template_id', 'document_templates', 'isd', 'tmpl');
            $table->unsignedSmallInteger('template_version');
            $table->string('serial_no', 40);
            $table->char('verification_code', 12);
            $table->string('subject_type', 40);
            $table->unsignedBigInteger('subject_id');
            $table->json('content_snapshot');
            $table->unsignedBigInteger('stored_file_id');
            $table->tenantForeign('stored_file_id', 'stored_files', 'isd', 'file');
            $table->unsignedBigInteger('issued_by');
            $table->tenantForeign('issued_by', 'users', 'isd', 'issby');
            $table->dateTime('issued_at');
            $table->unsignedSmallInteger('reprint_count')->default(0);
            $table->string('status', 32)->default('issued');
            $table->unsignedBigInteger('superseded_by_id')->nullable();
            $table->tenantForeign('superseded_by_id', 'issued_documents', 'isd', 'supby');
            $table->dateTime('revoked_at')->nullable();
            $table->string('revoked_reason', 255)->nullable();

            $table->unique(['organization_id', 'document_type', 'serial_no'], 'uq_isd_serial');
            $table->unique(['verification_code'], 'uq_isd_code');
            $table->index(['organization_id', 'subject_type', 'subject_id'], 'ix_isd_subject');
            $table->index(['organization_id', 'branch_id', 'document_type', 'status'], 'ix_isd_org_br_type_st');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('issued_documents');
    }
};
