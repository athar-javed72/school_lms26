<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('period_locks', function (Blueprint $table): void {
            $table->tenantColumns('plk');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->keyColumn('branch_id');
            $table->string('module', 30);
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 32);
            $table->dateTime('locked_at');
            $table->unsignedBigInteger('locked_by');
            $table->dateTime('unlocked_at')->nullable();
            $table->unsignedBigInteger('unlocked_by')->nullable();
            $table->unsignedBigInteger('unlock_request_id')->nullable();
            $table->dateTime('relock_due_at')->nullable();

            $table->unique(['organization_id', 'branch_key', 'module', 'period_start'], 'uq_plk_period');
            $table->tenantForeign('branch_id', 'branches', 'plk', 'branch');
            $table->tenantForeign('locked_by', 'users', 'plk', 'lckby');
            $table->tenantForeign('unlocked_by', 'users', 'plk', 'ulckby');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('period_locks');
    }
};
