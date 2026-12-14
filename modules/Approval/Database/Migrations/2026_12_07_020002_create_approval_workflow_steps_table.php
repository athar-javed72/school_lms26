<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_workflow_steps', function (Blueprint $table): void {
            $table->tenantChildColumns('aws');
            $table->unsignedBigInteger('approval_workflow_id');
            $table->unsignedTinyInteger('step_order');
            $table->string('name', 150);
            $table->string('resolver_type', 60);
            $table->json('resolver_config');
            $table->string('mode', 10)->default('any');
            $table->json('condition')->nullable();
            $table->json('skip_rule')->nullable();
            $table->unsignedSmallInteger('sla_hours')->nullable();
            $table->json('escalation')->nullable();

            $table->unique(['approval_workflow_id', 'step_order'], 'uq_aws_order');
            $table->tenantForeign('approval_workflow_id', 'approval_workflows', 'aws', 'awf');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_workflow_steps');
    }
};
