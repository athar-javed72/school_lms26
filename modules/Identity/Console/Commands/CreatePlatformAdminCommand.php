<?php

declare(strict_types=1);

namespace Modules\Identity\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Services\PhoneNumberNormalizer;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\PlatformUserRole;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;

final class CreatePlatformAdminCommand extends Command
{
    protected $signature = 'identity:create-platform-admin
                            {--additional : Allow creating another super admin when one already exists}';

    protected $description = 'Create a platform super admin (interactive)';

    public function handle(PhoneNumberNormalizer $phoneNormalizer): int
    {
        $superAdminRole = Role::query()->withoutGlobalScopes()->where('slug', 'platform_super_admin')->first();
        if ($superAdminRole === null) {
            $this->components->error('Run identity:sync-permissions first.');

            return self::FAILURE;
        }

        $existingSuperAdmin = PlatformUserRole::query()
            ->where('role_id', $superAdminRole->id)
            ->whereNull('revoked_at')
            ->exists();

        if ($existingSuperAdmin && ! $this->option('additional')) {
            $this->components->error('A platform super admin already exists. Pass --additional to create another.');

            return self::FAILURE;
        }

        $name = (string) $this->ask('Full name');
        $email = mb_strtolower(trim((string) $this->ask('Email')));
        $mobileRaw = (string) $this->ask('Mobile (E.164 or local)');
        $mobile = $phoneNormalizer->isValid($mobileRaw) ? $phoneNormalizer->toE164($mobileRaw) : null;

        $assignRandomPassword = $this->confirm('Generate a random password and force change on first login?', true);
        $password = $assignRandomPassword ? Str::password(24) : '';

        if ($password === '' && ! $assignRandomPassword) {
            $password = (string) $this->secret('Password (min 12 characters)');
        }

        $user = DB::transaction(function () use ($name, $email, $mobile, $password, $superAdminRole): User {
            $user = User::withoutAuditing(function () use ($name, $email, $mobile, $password): User {
                return User::factory()->platformUser()->create([
                    'name' => $name,
                    'email' => $email,
                    'mobile_e164' => $mobile,
                    'password' => $password,
                    'locale' => 'en',
                    'status' => UserStatus::Active,
                    'must_change_password' => true,
                ]);
            });

            PlatformUserRole::query()->create([
                'user_id' => $user->id,
                'role_id' => $superAdminRole->id,
                'assigned_by' => $user->id,
                'reason' => 'identity:create-platform-admin',
                'created_at' => now(),
            ]);

            return $user;
        });

        $this->components->info("Platform admin created: {$user->email} (uuid {$user->uuid})");

        if ($assignRandomPassword) {
            $this->line('Random password was set; user must change password on first login.');
        }

        return self::SUCCESS;
    }
}
