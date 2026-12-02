<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institutions', function (Blueprint $table): void {
            $table->tenantColumns('ins', withUserForeignKeys: false);
            $table->string('name', 150);
            $table->string('name_ur', 150)->nullable();
            $table->string('short_name', 150)->nullable();
            $table->string('type', 32);
            $table->string('curriculum', 32);
            $table->string('registration_no', 60)->nullable();
            $table->unsignedBigInteger('logo_file_id')->nullable();
            $table->string('address', 255)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 191)->nullable();
            $table->boolean('is_active')->default(true);
            $table->softDeletesWithUser('ins', withUserForeignKeys: false);

            $table->unique(['organization_id', 'name'], 'uq_ins_name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('institutions');
    }
};
