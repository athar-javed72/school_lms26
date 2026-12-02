<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sessions', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->unsignedBigInteger('organization_id')->nullable();
            $table->foreignId('user_id')->nullable()->index('ix_ses_user');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index('ix_ses_last_activity');

            $table->index(['organization_id', 'user_id'], 'ix_ses_org_user');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
    }
};
