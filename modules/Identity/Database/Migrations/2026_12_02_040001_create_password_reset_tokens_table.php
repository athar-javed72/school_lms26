<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('password_reset_tokens', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organization_id')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->char('token_hash', 64);
            $table->string('channel', 10);
            $table->dateTime('created_at');
            $table->dateTime('expires_at');
            $table->dateTime('used_at')->nullable();

            $table->foreign('user_id', 'fk_prt_user')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();

            $table->index(['user_id', 'created_at'], 'ix_prt_user');
            $table->unique('token_hash', 'uq_prt_hash');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('password_reset_tokens');
    }
};
