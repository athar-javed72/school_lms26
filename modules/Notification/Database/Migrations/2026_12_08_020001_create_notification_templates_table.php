<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_templates', function (Blueprint $table): void {
            $table->tenantColumns('ntp');
            $table->string('event_key', 80);
            $table->string('channel', 20);
            $table->string('locale', 5);
            $table->unsignedBigInteger('institution_id')->nullable();
            $table->keyColumn('institution_id');
            $table->string('subject', 200)->nullable();
            $table->text('body');
            $table->string('provider_template_ref', 100)->nullable();
            $table->boolean('is_active')->default(true);
            $table->softDeletesWithUser('ntp');

            $table->unique(
                ['organization_id', 'event_key', 'channel', 'locale', 'institution_key'],
                'uq_ntp',
            );
            $table->tenantForeign('institution_id', 'institutions', 'ntp', 'institution');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_templates');
    }
};
