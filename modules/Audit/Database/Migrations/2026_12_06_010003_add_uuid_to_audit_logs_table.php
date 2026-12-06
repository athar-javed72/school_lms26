<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->char('uuid', 26)->nullable()->after('id');
            $table->index(['organization_id', 'uuid'], 'ix_aud_uuid');
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->dropIndex('ix_aud_uuid');
            $table->dropColumn('uuid');
        });
    }
};
