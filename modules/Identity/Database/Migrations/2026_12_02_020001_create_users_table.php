<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->publicUlid('usr');
            $table->unsignedBigInteger('organization_id')->nullable();
            $table->keyColumn('organization_id', 'organization_key');
            $table->string('name', 150);
            $table->string('name_ur', 150)->nullable();
            $table->string('email', 191)->nullable();
            $table->string('mobile_e164', 16)->nullable();
            $table->string('username', 60)->nullable();
            $table->string('password', 255);
            $table->string('locale', 5)->default('en');
            $table->string('status', 32)->default('active');
            $table->boolean('must_change_password')->default(false);
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->dateTime('two_factor_confirmed_at')->nullable();
            $table->dateTime('email_verified_at')->nullable();
            $table->dateTime('mobile_verified_at')->nullable();
            $table->unsignedSmallInteger('failed_login_count')->default(0);
            $table->dateTime('locked_until')->nullable();
            $table->dateTime('password_changed_at')->nullable();
            $table->dateTime('last_login_at')->nullable();
            $table->string('last_login_ip', 45)->nullable();
            $table->unsignedBigInteger('preferred_branch_id')->nullable();
            $table->string('preferred_portal', 20)->nullable();
            $table->rememberToken();
            $table->dateTime('deactivated_at')->nullable();
            $table->datetimes();

            $table->unique(['organization_id', 'id'], 'uq_usr_org_id');
            $table->unique(['organization_key', 'email'], 'uq_usr_email');
            $table->unique(['organization_key', 'mobile_e164'], 'uq_usr_mobile');
            $table->unique(['organization_key', 'username'], 'uq_usr_username');
            $table->foreign('organization_id', 'fk_usr_org')
                ->references('id')
                ->on('organizations')
                ->restrictOnDelete();
            $table->tenantForeign('preferred_branch_id', 'branches', 'usr', 'pref_brn');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
