<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_templates', function (Blueprint $table): void {
            $table->tenantColumns('dtp');
            $table->unsignedBigInteger('institution_id')->nullable();
            $table->tenantForeign('institution_id', 'institutions', 'dtp', 'inst');
            $table->keyColumn('institution_id', 'institution_key');
            $table->string('document_type', 60);
            $table->string('name', 150);
            $table->string('locale_mode', 10)->default('en');
            $table->string('paper_size', 20)->default('a4');
            $table->string('orientation', 10)->default('portrait');
            $table->string('view_key', 150);
            $table->json('options');
            $table->boolean('is_default')->default(false);
            $table->activeMarker('is_default = 1', 'default_marker');
            $table->unsignedSmallInteger('version')->default(1);
            $table->softDeletesWithUser('dtp');

            $table->unique(
                ['organization_id', 'institution_key', 'document_type', 'default_marker'],
                'uq_dtp_default',
            );
            $table->index(
                ['organization_id', 'document_type', 'institution_id'],
                'ix_dtp_org_type_inst',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_templates');
    }
};
