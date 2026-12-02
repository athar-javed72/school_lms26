<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usage_counters', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->date('counter_date');
            $table->string('metric', 40);
            $table->bigInteger('value')->default(0);
            $table->datetimes();

            $table->unique(['organization_id', 'counter_date', 'metric'], 'uq_usc');
            $table->foreign('organization_id', 'fk_usc_org')
                ->references('id')
                ->on('organizations')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usage_counters');
    }
};
