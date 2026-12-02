<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('file_attachments', function (Blueprint $table): void {
            $table->tenantChildColumns('fat');
            $table->unsignedBigInteger('stored_file_id');
            $table->string('attachable_type', 40);
            $table->unsignedBigInteger('attachable_id');
            $table->string('collection', 50);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('caption', 255)->nullable();

            $table->tenantForeign('stored_file_id', 'stored_files', 'fat', 'file');
            $table->index(
                ['organization_id', 'attachable_type', 'attachable_id', 'collection'],
                'ix_fat_target',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('file_attachments');
    }
};
