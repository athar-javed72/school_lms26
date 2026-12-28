<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('study_group_levels', function (Blueprint $table): void {
            $table->tenantChildColumns('sgl');
            $table->unsignedBigInteger('study_group_id');
            $table->unsignedBigInteger('education_level_id');

            $table->unique(['organization_id', 'study_group_id', 'education_level_id'], 'uq_sgl');
            $table->index(['organization_id', 'education_level_id'], 'ix_sgl_level');

            $table->tenantForeign('study_group_id', 'study_groups', 'sgl', 'group');
            $table->tenantForeign('education_level_id', 'education_levels', 'sgl', 'level');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('study_group_levels');
    }
};
