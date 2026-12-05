<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_onboarding_steps', function (Blueprint $table): void {
            $table->tenantChildColumns('oos');
            $table->string('step_key', 60);
            $table->dateTime('completed_at');
            $table->unsignedBigInteger('completed_by');

            $table->unique(['organization_id', 'step_key'], 'uq_oos');
            $table->tenantForeign('completed_by', 'users', 'oos', 'cmpby');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_onboarding_steps');
    }
};
