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
        Schema::create('teaching_groups', function (Blueprint $table): void {
            $table->tenantColumns('tgp');
            $table->branchColumns('tgp');
            $table->unsignedBigInteger('academic_class_id');
            $table->unsignedBigInteger('academic_session_id');
            $table->unsignedBigInteger('subject_id');
            $table->string('name', 60);
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->unsignedBigInteger('room_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->softDeletesWithUser('tgp');

            $table->unique(['organization_id', 'academic_class_id', 'subject_id', 'name'], 'uq_tgp');
            $table->index(['organization_id', 'branch_id', 'academic_session_id'], 'ix_tgp_session');

            $table->tenantForeign('academic_class_id', 'academic_classes', 'tgp', 'class');
            $table->tenantForeign('academic_session_id', 'academic_sessions', 'tgp', 'session');
            $table->tenantForeign('subject_id', 'subjects', 'tgp', 'subject');
            $table->tenantForeign('room_id', 'rooms', 'tgp', 'room');
        });

        DB::statement('ALTER TABLE teaching_groups ADD CONSTRAINT ck_tgp_capacity CHECK (capacity IS NULL OR capacity >= 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('teaching_groups');
    }
};
