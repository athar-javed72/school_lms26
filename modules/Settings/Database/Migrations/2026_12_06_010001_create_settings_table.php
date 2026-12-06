<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table): void {
            $table->tenantColumns('set');
            $table->string('scope_type', 20);
            $table->unsignedBigInteger('scope_id');
            $table->string('setting_key', 120);
            $table->json('value');
            $table->unique(
                ['organization_id', 'scope_type', 'scope_id', 'setting_key'],
                'uq_set_scope_key',
            );
            $table->index(
                ['organization_id', 'setting_key'],
                'ix_set_org_key',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
