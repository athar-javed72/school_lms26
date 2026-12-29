<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('class_subjects', function (Blueprint $table): void {
            $table->tenantChildColumns('csb');
            $table->branchColumns('csb');
            $table->unsignedBigInteger('academic_class_id');
            $table->unsignedBigInteger('subject_id');
            $table->string('requirement', 20);
            $table->string('alternative_set', 40)->nullable();
            $table->string('elective_bucket', 40)->nullable();
            $table->unsignedTinyInteger('periods_per_week');
            $table->json('components');
            $table->string('qualification', 20)->nullable();
            $table->boolean('is_active')->default(true);

            $table->unique(['organization_id', 'academic_class_id', 'subject_id'], 'uq_csb');
            $table->index(['organization_id', 'branch_id', 'academic_class_id'], 'ix_csb_branch_class');
            $table->index(['organization_id', 'subject_id'], 'ix_csb_subject');

            $table->tenantForeign('academic_class_id', 'academic_classes', 'csb', 'class');
            $table->tenantForeign('subject_id', 'subjects', 'csb', 'subject');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_subjects');
    }
};
