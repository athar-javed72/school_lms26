<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_rules', function (Blueprint $table): void {
            $table->tenantColumns('nrl');
            $table->string('event_key', 80);
            $table->json('channels');
            $table->json('recipient_resolvers');
            $table->boolean('is_enabled')->default(true);
            $table->boolean('is_critical')->default(false);
            $table->boolean('quiet_hours_exempt')->default(false);
            $table->json('conditions')->nullable();

            $table->unique(['organization_id', 'event_key'], 'uq_nrl');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_rules');
    }
};
