<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_mappings', function (Blueprint $table): void {
            $table->tenantColumns('imm');
            $table->string('import_type', 60);
            $table->string('name', 100);
            $table->json('mapping');

            $table->unique(['organization_id', 'import_type', 'name'], 'uq_imm');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_mappings');
    }
};
