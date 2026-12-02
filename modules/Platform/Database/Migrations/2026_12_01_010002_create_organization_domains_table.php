<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_domains', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->string('domain', 191)->unique('uq_odm_domain');
            $table->string('type', 32);
            $table->boolean('is_primary')->default(false);
            $table->char('verification_token', 40)->nullable();
            $table->dateTime('verified_at')->nullable();
            $table->string('tls_status', 32)->nullable();
            $table->dateTime('redirect_until')->nullable();
            $table->datetimes();

            $table->index('organization_id', 'ix_odm_org');
            $table->foreign('organization_id', 'fk_odm_org')
                ->references('id')
                ->on('organizations')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_domains');
    }
};
