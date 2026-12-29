<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_classes', function (Blueprint $table): void {
            $table->tenantColumns('acl');
            $table->branchColumns('acl');
            $table->unsignedBigInteger('academic_session_id');
            $table->unsignedBigInteger('education_level_id');
            $table->unsignedBigInteger('study_group_id');
            $table->string('name', 100);
            $table->string('name_ur', 100);
            $table->unsignedSmallInteger('display_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->softDeletesWithUser('acl');

            $table->unique(
                ['organization_id', 'branch_id', 'academic_session_id', 'education_level_id', 'study_group_id'],
                'uq_acl',
            );
            $table->index(['organization_id', 'branch_id', 'academic_session_id'], 'ix_acl_session');

            $table->tenantForeign('academic_session_id', 'academic_sessions', 'acl', 'session');
            $table->tenantForeign('education_level_id', 'education_levels', 'acl', 'level');
            $table->tenantForeign('study_group_id', 'study_groups', 'acl', 'group');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_classes');
    }
};
