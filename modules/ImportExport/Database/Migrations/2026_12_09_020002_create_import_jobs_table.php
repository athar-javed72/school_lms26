<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_jobs', function (Blueprint $table): void {
            $table->tenantColumns('imj');
            $table->string('import_type', 60);
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('stored_file_id');
            $table->unsignedBigInteger('import_mapping_id')->nullable();
            $table->json('column_mapping');
            $table->json('options');
            $table->string('status', 32)->default('uploaded');
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('valid_rows')->default(0);
            $table->unsignedInteger('warning_rows')->default(0);
            $table->unsignedInteger('error_rows')->default(0);
            $table->unsignedInteger('imported_rows')->default(0);
            $table->unsignedBigInteger('error_file_id')->nullable();
            $table->unsignedBigInteger('bulk_operation_id')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();

            $table->index(['organization_id', 'import_type', 'created_at'], 'ix_imj_org');
            $table->tenantForeign('user_id', 'users', 'imj', 'user');
            $table->tenantForeign('branch_id', 'branches', 'imj', 'branch');
            $table->tenantForeign('stored_file_id', 'stored_files', 'imj', 'file');
            $table->tenantForeign('import_mapping_id', 'import_mappings', 'imj', 'map');
            $table->tenantForeign('error_file_id', 'stored_files', 'imj', 'errfile');
            $table->tenantForeign('bulk_operation_id', 'bulk_operations', 'imj', 'bop');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_jobs');
    }
};
