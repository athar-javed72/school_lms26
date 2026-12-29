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
        Schema::create('education_level_progressions', function (Blueprint $table): void {
            $table->tenantChildColumns('elp');
            $table->unsignedBigInteger('from_level_id');
            $table->unsignedBigInteger('to_level_id');
            $table->string('track', 20);
            $table->boolean('is_default')->default(false);
            $table->activeMarker('is_default = 1', 'default_marker');

            $table->unique(['organization_id', 'from_level_id', 'to_level_id'], 'uq_elp_pair');
            $table->unique(['organization_id', 'from_level_id', 'track', 'default_marker'], 'uq_elp_default');
            $table->index(['organization_id', 'to_level_id'], 'ix_elp_to_level');

            $table->tenantForeign('from_level_id', 'education_levels', 'elp', 'from');
            $table->tenantForeign('to_level_id', 'education_levels', 'elp', 'to');
        });

        DB::statement('ALTER TABLE education_level_progressions ADD CONSTRAINT ck_elp_diff CHECK (from_level_id <> to_level_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('education_level_progressions');
    }
};
