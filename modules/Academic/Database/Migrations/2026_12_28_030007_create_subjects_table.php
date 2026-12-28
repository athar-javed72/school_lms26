<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subjects', function (Blueprint $table): void {
            $table->tenantColumns('sub');
            $table->unsignedBigInteger('institution_id');
            $table->string('code', 20);
            $table->string('name', 100);
            $table->string('name_ur', 100);
            $table->string('type', 20);
            $table->json('default_components');
            $table->boolean('is_board_subject')->default(false);
            $table->unsignedBigInteger('department_id')->nullable();
            $table->char('color', 7)->nullable();
            $table->boolean('is_active')->default(true);
            $table->softDeletesWithUser('sub');

            $table->unique(['organization_id', 'institution_id', 'code'], 'uq_sub_code');
            $table->index(['organization_id', 'institution_id', 'is_active'], 'ix_sub_inst_active');

            $table->tenantForeign('institution_id', 'institutions', 'sub');
            $table->tenantForeign('department_id', 'departments', 'sub');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subjects');
    }
};
