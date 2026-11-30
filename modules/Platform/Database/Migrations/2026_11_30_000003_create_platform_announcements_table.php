<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_announcements', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 200);
            $table->text('body');
            $table->string('audience', 32);
            $table->unsignedBigInteger('plan_id')->nullable();
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->dateTime('published_at')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->datetimes();

            $table->index(['audience', 'published_at'], 'ix_pan_audience_published');
            $table->foreign('plan_id', 'fk_pan_plan')
                ->references('id')
                ->on('plans')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_announcements');
    }
};
