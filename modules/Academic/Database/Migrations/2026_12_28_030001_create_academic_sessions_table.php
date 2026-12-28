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
        Schema::create('academic_sessions', function (Blueprint $table): void {
            $table->tenantColumns('acs');
            $table->unsignedBigInteger('institution_id');
            $table->string('track', 20);
            $table->string('name', 30);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->date('admission_opens_on')->nullable();
            $table->date('admission_closes_on')->nullable();
            $table->date('promotion_date')->nullable();
            $table->string('status', 32);
            $table->activeMarker("status = 'active'", 'active_marker');
            $table->activeMarker("status = 'planning'", 'planning_marker');
            $table->dateTime('activated_at')->nullable();
            $table->dateTime('closing_started_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->unsignedBigInteger('closed_by')->nullable();

            $table->unique(['organization_id', 'institution_id', 'track', 'name'], 'uq_acs_name');
            $table->unique(['organization_id', 'institution_id', 'track', 'active_marker'], 'uq_acs_active');
            $table->unique(['organization_id', 'institution_id', 'track', 'planning_marker'], 'uq_acs_planning');
            $table->index(['organization_id', 'institution_id', 'status'], 'ix_acs_inst_status');

            $table->tenantForeign('institution_id', 'institutions', 'acs');
            $table->tenantForeign('closed_by', 'users', 'acs', 'clby');
        });

        DB::statement('ALTER TABLE academic_sessions ADD CONSTRAINT ck_acs_dates CHECK (ends_on > starts_on)');
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_sessions');
    }
};
