<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 120)->unique('uq_prm_key');
            $table->string('module', 40);
            $table->string('resource', 60);
            $table->string('action', 40);
            $table->string('label_en', 200);
            $table->string('label_ur', 200)->nullable();
            $table->boolean('is_sensitive')->default(false);
            $table->boolean('org_scope_only')->default(false);
            $table->json('allowed_scope_types');
            $table->string('portal', 20);
            $table->string('release', 5);
            $table->json('default_template_roles');
            $table->boolean('is_deprecated')->default(false);
            $table->datetimes();

            $table->index(['module', 'resource'], 'ix_prm_module');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('permissions');
    }
};
