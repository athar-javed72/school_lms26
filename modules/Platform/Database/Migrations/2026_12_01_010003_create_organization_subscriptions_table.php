<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('plan_id');
            $table->string('status', 32);
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('billing_cycle', 20)->nullable();
            $table->text('notes')->nullable();
            $table->datetimes();

            $table->index(['organization_id', 'status'], 'ix_osb_org_status');
            $table->foreign('organization_id', 'fk_osb_org')
                ->references('id')
                ->on('organizations')
                ->restrictOnDelete();
            $table->foreign('plan_id', 'fk_osb_plan')
                ->references('id')
                ->on('plans')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_subscriptions');
    }
};
