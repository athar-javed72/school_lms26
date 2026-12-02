<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->publicUlid('rol');
            $table->unsignedBigInteger('organization_id')->nullable();
            $table->keyColumn('organization_id', 'organization_key');
            $table->string('slug', 60);
            $table->string('name', 100);
            $table->string('name_ur', 100)->nullable();
            $table->string('portal', 20);
            $table->string('template_slug', 60)->nullable();
            $table->unsignedSmallInteger('template_version')->nullable();
            $table->boolean('is_customized')->default(false);
            $table->boolean('is_locked')->default(false);
            $table->string('default_visibility', 20);
            $table->boolean('requires_two_factor')->default(false);
            $table->string('description', 500)->nullable();
            $table->datetimes();

            $table->unique(['organization_key', 'slug'], 'uq_rol_slug');
            $table->unique(['organization_id', 'id'], 'uq_rol_org_id');
            $table->foreign('organization_id', 'fk_rol_org')
                ->references('id')
                ->on('organizations')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roles');
    }
};
