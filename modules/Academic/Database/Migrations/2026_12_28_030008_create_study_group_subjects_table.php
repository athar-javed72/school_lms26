<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('study_group_subjects', function (Blueprint $table): void {
            $table->tenantChildColumns('sgs');
            $table->unsignedBigInteger('study_group_id');
            $table->unsignedBigInteger('education_level_id');
            $table->unsignedBigInteger('subject_id');
            $table->string('requirement', 20);
            $table->string('alternative_set', 40)->nullable();
            $table->string('elective_bucket', 40)->nullable();
            $table->unsignedTinyInteger('default_periods_per_week');
            $table->json('default_components')->nullable();
            $table->string('default_qualification', 20)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);

            $table->unique(
                ['organization_id', 'study_group_id', 'education_level_id', 'subject_id'],
                'uq_sgs',
            );
            $table->index(['organization_id', 'study_group_id', 'education_level_id', 'sort_order'], 'ix_sgs_group_level');
            $table->index(['organization_id', 'subject_id'], 'ix_sgs_subject');

            $table->tenantForeign('study_group_id', 'study_groups', 'sgs', 'group');
            $table->tenantForeign('education_level_id', 'education_levels', 'sgs', 'level');
            $table->tenantForeign('subject_id', 'subjects', 'sgs', 'subject');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('study_group_subjects');
    }
};
