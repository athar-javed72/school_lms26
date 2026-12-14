<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_request_steps', function (Blueprint $table): void {
            $table->tenantChildColumns('ars');
            $table->unsignedBigInteger('approval_request_id');
            $table->unsignedTinyInteger('step_order');
            $table->string('name', 150);
            $table->string('resolver_type', 60);
            $table->json('resolver_config');
            $table->string('mode', 10)->default('any');
            $table->json('condition')->nullable();
            $table->string('status', 32);
            $table->dateTime('due_at')->nullable();
            $table->dateTime('decided_at')->nullable();

            $table->unique(['approval_request_id', 'step_order'], 'uq_ars');
            $table->tenantForeign('approval_request_id', 'approval_requests', 'ars', 'arq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_request_steps');
    }
};
