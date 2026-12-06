<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_workflows', function (Blueprint $table): void {
            $table->tenantColumns('awf');
            $table->string('request_type', 60);
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->keyColumn('branch_id');
            $table->string('name', 150);
            $table->unsignedSmallInteger('version');
            $table->boolean('is_active')->default(true);
            $table->activeMarker();
            $table->softDeletesWithUser('awf');

            $table->unique(
                ['organization_id', 'request_type', 'branch_key', 'active_marker'],
                'uq_awf_active',
            );
            $table->index(
                ['organization_id', 'request_type', 'branch_id'],
                'ix_awf_type_branch',
            );
            $table->tenantForeign('branch_id', 'branches', 'awf', 'branch');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_workflows');
    }
};
