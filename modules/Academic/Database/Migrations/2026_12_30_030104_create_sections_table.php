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
        Schema::create('sections', function (Blueprint $table): void {
            $table->tenantColumns('sec');
            $table->branchColumns('sec');
            $table->unsignedBigInteger('academic_class_id');
            $table->unsignedBigInteger('academic_session_id');
            $table->string('name', 30);
            $table->unsignedSmallInteger('capacity');
            $table->unsignedBigInteger('shift_id')->nullable();
            $table->string('wing', 10)->nullable();
            // DEC-245: FK to employees is added in P05.1 once HR creates employees.
            $table->unsignedBigInteger('class_teacher_employee_id')->nullable();
            $table->unsignedBigInteger('room_id')->nullable();
            $table->unsignedSmallInteger('display_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->softDeletesWithUser('sec');

            $table->unique(['organization_id', 'academic_class_id', 'name'], 'uq_sec_name');
            $table->index(['organization_id', 'branch_id', 'academic_session_id'], 'ix_sec_session');
            $table->index(['organization_id', 'class_teacher_employee_id'], 'ix_sec_ct');

            $table->tenantForeign('academic_class_id', 'academic_classes', 'sec', 'class');
            $table->tenantForeign('academic_session_id', 'academic_sessions', 'sec', 'session');
            $table->tenantForeign('shift_id', 'shifts', 'sec', 'shift');
            $table->tenantForeign('room_id', 'rooms', 'sec', 'room');
        });

        DB::statement('ALTER TABLE sections ADD CONSTRAINT ck_sec_capacity CHECK (capacity >= 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('sections');
    }
};
