<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('export_jobs', function (Blueprint $table): void {
            $table->tenantColumns('exj');
            $table->string('export_type', 60);
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->json('filters');
            $table->string('format', 10);
            $table->string('status', 32)->default('queued');
            $table->unsignedInteger('row_count')->nullable();
            $table->unsignedBigInteger('stored_file_id')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('finished_at')->nullable();

            $table->index(['organization_id', 'user_id', 'created_at'], 'ix_exj_user');
            $table->tenantForeign('user_id', 'users', 'exj', 'user');
            $table->tenantForeign('branch_id', 'branches', 'exj', 'branch');
            $table->tenantForeign('stored_file_id', 'stored_files', 'exj', 'file');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('export_jobs');
    }
};
