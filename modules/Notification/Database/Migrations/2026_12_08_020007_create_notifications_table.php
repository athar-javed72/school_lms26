<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Laravel database notification channel table, tenant-tagged (D07 7.12).
        Schema::create('notifications', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->unsignedBigInteger('organization_id');
            $table->string('type', 191);
            $table->string('notifiable_type', 40);
            $table->unsignedBigInteger('notifiable_id');
            $table->json('data');
            $table->dateTime('read_at')->nullable();
            $table->datetimes();

            $table->index(
                ['organization_id', 'notifiable_type', 'notifiable_id', 'read_at'],
                'ix_ntf_inbox',
            );
            $table->foreign('organization_id', 'fk_ntf_org')
                ->references('id')
                ->on('organizations')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
