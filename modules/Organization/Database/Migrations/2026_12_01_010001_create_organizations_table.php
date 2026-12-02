<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table): void {
            $table->id();
            $table->publicUlid('org');
            $table->string('slug', 60)->unique('uq_org_slug');
            $table->string('legal_name', 150);
            $table->string('display_name', 150);
            $table->string('display_name_ur', 150)->nullable();
            $table->string('status', 32)->default('trial');
            $table->string('timezone', 40)->default('Asia/Karachi');
            $table->char('currency', 3)->default('PKR');
            $table->string('default_locale', 5)->default('en');
            $table->unsignedTinyInteger('fiscal_year_start_month')->default(7);
            $table->string('ntn', 20)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 191)->nullable();
            $table->unsignedBigInteger('logo_file_id')->nullable();
            $table->dateTime('trial_ends_at')->nullable();
            $table->dateTime('suspended_at')->nullable();
            $table->dateTime('archived_at')->nullable();
            $table->datetimes();

            $table->index('status', 'ix_org_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organizations');
    }
};
