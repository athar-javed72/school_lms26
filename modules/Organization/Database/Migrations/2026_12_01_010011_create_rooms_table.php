<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rooms', function (Blueprint $table): void {
            $table->tenantColumns('rom', withUserForeignKeys: false);
            $table->branchColumns('rom');
            $table->string('name', 100);
            $table->string('code', 30);
            $table->string('type', 32);
            $table->unsignedSmallInteger('capacity');
            $table->string('floor', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->softDeletesWithUser('rom', withUserForeignKeys: false);

            $table->unique(['organization_id', 'branch_id', 'code'], 'uq_rom_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rooms');
    }
};
