<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Partition-ready [L] log table without foreign keys (DEC-48; monthly partitions per D08 8.1).
        Schema::create('notification_dispatches', function (Blueprint $table): void {
            $table->unsignedBigInteger('id', true);
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('event_key', 80);
            $table->string('channel', 20);
            $table->string('recipient_type', 40);
            $table->unsignedBigInteger('recipient_id');
            $table->string('recipient_address', 191);
            $table->unsignedBigInteger('notification_template_id')->nullable();
            $table->string('locale', 5);
            $table->string('rendered_subject', 200)->nullable();
            $table->text('rendered_body');
            $table->unsignedTinyInteger('segments')->nullable();
            $table->char('dedupe_key', 64);
            $table->string('status', 32)->default('queued');
            $table->dateTime('scheduled_for')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->unsignedBigInteger('notification_provider_id')->nullable();
            $table->string('provider_message_id', 100)->nullable();
            $table->decimal('cost_units', 10, 4)->nullable();
            $table->string('source_type', 40)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->dateTime('created_at', 3);

            $table->primary(['id', 'created_at']);
            $table->index(['organization_id', 'created_at'], 'ix_ndp_org_time');
            $table->index(['organization_id', 'recipient_type', 'recipient_id', 'created_at'], 'ix_ndp_recipient');
            $table->index(['status', 'scheduled_for'], 'ix_ndp_pending');
            $table->index(['organization_id', 'dedupe_key', 'created_at'], 'ix_ndp_dedupe');
            $table->index(['provider_message_id'], 'ix_ndp_provider_msg');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_dispatches');
    }
};
