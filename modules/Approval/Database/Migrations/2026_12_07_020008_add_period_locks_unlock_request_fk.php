<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('period_locks', function (Blueprint $table): void {
            $table->tenantForeign('unlock_request_id', 'approval_requests', 'plk', 'ulreq');
        });
    }

    public function down(): void
    {
        Schema::table('period_locks', function (Blueprint $table): void {
            $table->dropForeign('fk_plk_ulreq');
        });
    }
};
