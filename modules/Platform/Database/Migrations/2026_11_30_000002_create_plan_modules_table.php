<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_modules', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('plan_id');
            $table->string('module_key', 40);
            $table->datetimes();

            $table->unique(['plan_id', 'module_key'], 'uq_plm');
            $table->foreign('plan_id', 'fk_plm_plan')
                ->references('id')
                ->on('plans')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_modules');
    }
};
