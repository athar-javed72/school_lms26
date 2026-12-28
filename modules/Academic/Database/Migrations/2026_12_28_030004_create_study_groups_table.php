<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('study_groups', function (Blueprint $table): void {
            $table->tenantColumns('stg');
            $table->unsignedBigInteger('institution_id');
            $table->string('code', 20);
            $table->string('name', 100);
            $table->string('name_ur', 100);
            $table->string('track', 20);
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->softDeletesWithUser('stg');

            $table->unique(['organization_id', 'institution_id', 'code'], 'uq_stg_code');
            $table->index(['organization_id', 'institution_id', 'track'], 'ix_stg_inst_track');

            $table->tenantForeign('institution_id', 'institutions', 'stg');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('study_groups');
    }
};
