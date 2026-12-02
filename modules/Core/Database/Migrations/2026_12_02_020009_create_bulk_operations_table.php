<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bulk_operations', function (Blueprint $table): void {
            $table->tenantColumns('bop');
            $table->string('operation_type', 60);
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->json('parameters');
            $table->char('job_batch_id', 36)->nullable();
            $table->string('status', 32)->default('pending');
            $table->unsignedInteger('total_items')->default(0);
            $table->unsignedInteger('processed_items')->default(0);
            $table->unsignedInteger('failed_items')->default(0);
            $table->unsignedBigInteger('result_file_id')->nullable();
            $table->json('summary')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();

            $table->index(['organization_id', 'user_id', 'created_at'], 'ix_bop_org_user');
            $table->tenantForeign('user_id', 'users', 'bop', 'user');
            $table->tenantForeign('branch_id', 'branches', 'bop', 'branch');
            $table->tenantForeign('result_file_id', 'stored_files', 'bop', 'resfile');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bulk_operations');
    }
};
