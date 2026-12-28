<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('study_group_elective_buckets', function (Blueprint $table): void {
            $table->tenantChildColumns('sgb');
            $table->unsignedBigInteger('study_group_id');
            $table->unsignedBigInteger('education_level_id');
            $table->string('bucket_code', 40);
            $table->string('label', 100);
            $table->string('label_ur', 100)->nullable();
            $table->unsignedTinyInteger('min_choices');
            $table->unsignedTinyInteger('max_choices');
            $table->string('timetable_block_label', 20)->nullable();

            $table->unique(
                ['organization_id', 'study_group_id', 'education_level_id', 'bucket_code'],
                'uq_sgb',
            );
            $table->index(['organization_id', 'education_level_id'], 'ix_sgb_level');

            $table->tenantForeign('study_group_id', 'study_groups', 'sgb', 'group');
            $table->tenantForeign('education_level_id', 'education_levels', 'sgb', 'level');
        });

        DB::statement('ALTER TABLE study_group_elective_buckets ADD CONSTRAINT ck_sgb_choices CHECK (max_choices >= min_choices)');
    }

    public function down(): void
    {
        Schema::dropIfExists('study_group_elective_buckets');
    }
};
