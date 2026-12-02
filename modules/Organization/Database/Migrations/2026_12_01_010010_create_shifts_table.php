<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $table): void {
            $table->tenantColumns('shf', withUserForeignKeys: false);
            $table->branchColumns('shf');
            $table->string('name', 150);
            $table->string('name_ur', 150)->nullable();
            $table->time('starts_at');
            $table->time('ends_at');
            $table->json('working_days');
            $table->boolean('is_default')->default(false);
            $table->softDeletesWithUser('shf', withUserForeignKeys: false);

            $table->unique(['organization_id', 'branch_id', 'name'], 'uq_shf_name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shifts');
    }
};
