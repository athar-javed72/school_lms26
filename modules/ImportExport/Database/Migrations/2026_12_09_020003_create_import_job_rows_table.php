<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_job_rows', function (Blueprint $table): void {
            $table->tenantChildColumns('imr');
            $table->unsignedBigInteger('import_job_id');
            $table->unsignedInteger('row_number');
            $table->string('status', 32);
            $table->json('data');
            $table->json('messages')->nullable();
            $table->string('created_record_type', 40)->nullable();
            $table->unsignedBigInteger('created_record_id')->nullable();

            $table->unique(['organization_id', 'import_job_id', 'row_number'], 'uq_imr');
            $table->index(['organization_id', 'import_job_id', 'status'], 'ix_imr_status');
            $table->tenantForeign('import_job_id', 'import_jobs', 'imr', 'job');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_job_rows');
    }
};
