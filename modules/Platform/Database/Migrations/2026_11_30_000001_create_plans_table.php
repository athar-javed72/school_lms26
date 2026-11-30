<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30)->unique('uq_pln_code');
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->money('display_price', nullable: true);
            $table->char('currency', 3)->default('PKR');
            $table->unsignedInteger('max_active_students')->nullable();
            $table->unsignedSmallInteger('max_branches')->nullable();
            $table->unsignedInteger('storage_gb')->nullable();
            $table->unsignedInteger('sms_credits_monthly')->nullable();
            $table->boolean('is_public')->default(true);
            $table->boolean('is_active')->default(true);
            $table->datetimes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};
