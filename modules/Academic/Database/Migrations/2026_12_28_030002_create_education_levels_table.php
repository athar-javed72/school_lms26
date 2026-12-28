<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('education_levels', function (Blueprint $table): void {
            $table->tenantColumns('edl');
            $table->unsignedBigInteger('institution_id');
            $table->string('code', 10);
            $table->string('name', 100);
            $table->string('name_ur', 100);
            $table->unsignedSmallInteger('display_order');
            $table->string('stage', 20);
            $table->string('track', 20);
            $table->unsignedTinyInteger('grade_equivalent')->nullable();
            $table->boolean('is_external_exam_level')->default(false);
            $table->boolean('has_board_assessment')->default(false);
            $table->boolean('student_login_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->softDeletesWithUser('edl');

            $table->unique(['organization_id', 'institution_id', 'code'], 'uq_edl_code');
            $table->index(['organization_id', 'institution_id', 'display_order'], 'ix_edl_order');

            $table->tenantForeign('institution_id', 'institutions', 'edl');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('education_levels');
    }
};
