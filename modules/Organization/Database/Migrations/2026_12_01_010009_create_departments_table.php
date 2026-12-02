<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table): void {
            $table->tenantColumns('dpt', withUserForeignKeys: false);
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->keyColumn('branch_id');
            $table->string('name', 150);
            $table->string('name_ur', 150)->nullable();
            $table->string('code', 30)->nullable();
            $table->softDeletesWithUser('dpt', withUserForeignKeys: false);

            $table->unique(['organization_id', 'branch_key', 'name'], 'uq_dpt_name');
            $table->index(['organization_id', 'branch_id'], 'ix_dpt_org_branch');
            $table->tenantForeign('branch_id', 'branches', 'dpt', 'branch');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('departments');
    }
};
