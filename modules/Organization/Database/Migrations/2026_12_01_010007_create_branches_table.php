<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table): void {
            $table->tenantColumns('brn', withUserForeignKeys: false);
            $table->unsignedBigInteger('institution_id');
            $table->string('code', 20);
            $table->string('name', 150);
            $table->string('name_ur', 150)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('district', 100)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 191)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedSmallInteger('geofence_radius_m')->nullable();
            $table->json('available_wings')->nullable();
            $table->date('opened_on')->nullable();
            $table->string('status', 32)->default('active');
            $table->dateTime('deactivated_at')->nullable();
            $table->softDeletesWithUser('brn', withUserForeignKeys: false);

            $table->unique(['organization_id', 'code'], 'uq_brn_code');
            $table->index(['organization_id', 'institution_id'], 'ix_brn_ins');
            $table->tenantForeign('institution_id', 'institutions', 'brn', 'ins');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branches');
    }
};
