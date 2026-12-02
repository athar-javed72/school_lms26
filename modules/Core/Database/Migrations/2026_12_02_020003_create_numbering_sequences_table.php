<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('numbering_sequences', function (Blueprint $table): void {
            $table->tenantChildColumns('nsq');
            $table->string('sequence_key', 60);
            $table->string('scope_type', 20);
            $table->unsignedBigInteger('scope_id');
            $table->string('period_key', 20)->default('');
            $table->string('format', 120);
            $table->unsignedBigInteger('next_value')->default(1);
            $table->unsignedTinyInteger('padding')->default(5);
            $table->boolean('is_gapless')->default(false);
            $table->string('reset_policy', 20)->default('never');

            $table->unique(
                ['organization_id', 'sequence_key', 'scope_type', 'scope_id', 'period_key'],
                'uq_nsq_scope',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('numbering_sequences');
    }
};
