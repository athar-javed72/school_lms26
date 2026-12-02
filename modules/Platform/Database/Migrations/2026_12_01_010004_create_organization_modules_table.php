<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_modules', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->string('module_key', 40);
            $table->boolean('is_enabled')->default(true);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->json('limit_overrides')->nullable();
            $table->string('reason', 255);
            $table->unsignedBigInteger('granted_by')->nullable();
            $table->datetimes();

            $table->unique(['organization_id', 'module_key'], 'uq_omd');
            $table->foreign('organization_id', 'fk_omd_org')
                ->references('id')
                ->on('organizations')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_modules');
    }
};
