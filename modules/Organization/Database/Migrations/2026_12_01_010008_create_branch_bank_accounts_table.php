<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_bank_accounts', function (Blueprint $table): void {
            $table->tenantColumns('bba', withUserForeignKeys: false);
            $table->branchColumns('bba');
            $table->string('bank_name', 100);
            $table->string('bank_branch', 150)->nullable();
            $table->string('account_title', 150);
            $table->string('account_number', 40);
            $table->string('iban', 34)->nullable();
            $table->boolean('is_default_for_vouchers')->default(false);
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->softDeletesWithUser('bba', withUserForeignKeys: false);

            $table->unique(['organization_id', 'branch_id', 'account_number'], 'uq_bba_acct');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_bank_accounts');
    }
};
