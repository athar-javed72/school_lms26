<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_preferences', function (Blueprint $table): void {
            $table->tenantChildColumns('npf');
            $table->unsignedBigInteger('user_id');
            $table->string('event_key', 80);
            $table->string('channel', 20);
            $table->boolean('is_enabled')->default(true);

            $table->unique(['organization_id', 'user_id', 'event_key', 'channel'], 'uq_npf');
            $table->tenantForeign('user_id', 'users', 'npf', 'user');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_preferences');
    }
};
