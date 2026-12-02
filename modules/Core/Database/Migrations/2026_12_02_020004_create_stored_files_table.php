<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stored_files', function (Blueprint $table): void {
            $table->tenantColumns('sfl');
            $table->string('disk', 30)->default('private');
            $table->string('path', 500);
            $table->string('original_name', 255);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->char('checksum_sha256', 64);
            $table->unsignedInteger('image_width')->nullable();
            $table->unsignedInteger('image_height')->nullable();
            $table->string('scan_status', 32)->default('pending');
            $table->string('purpose', 50);

            $table->index(['organization_id', 'created_at'], 'ix_sfl_org_created');
            $table->index(['organization_id', 'checksum_sha256'], 'ix_sfl_org_checksum');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stored_files');
    }
};
