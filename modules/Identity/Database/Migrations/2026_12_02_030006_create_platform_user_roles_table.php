<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_user_roles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('assigned_by');
            $table->string('reason', 255)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('revoked_at')->nullable();

            $table->unique(['user_id', 'role_id'], 'uq_pur');
            $table->foreign('user_id', 'fk_pur_user')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
            $table->foreign('role_id', 'fk_pur_role')
                ->references('id')
                ->on('roles')
                ->restrictOnDelete();
            $table->foreign('assigned_by', 'fk_pur_assigned_by')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_user_roles');
    }
};
