<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('translation_overrides', function (Blueprint $table): void {
            $table->tenantColumns('tro');
            $table->string('locale', 5);
            $table->string('translation_key', 191);
            $table->text('value');
            $table->unique(
                ['organization_id', 'locale', 'translation_key'],
                'uq_tro_locale_key',
            );
            $table->index(
                ['organization_id', 'locale'],
                'ix_tro_org_locale',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('translation_overrides');
    }
};
