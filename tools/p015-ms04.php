<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Laravel\Fortify\Fortify;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Models\PlatformUserRole;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Platform\Database\Seeders\PlanSeeder;
use PragmaRX\Google2FA\Google2FA;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$command = $argv[1] ?? 'seed';

match ($command) {
    'seed' => seedPlatformAdmin(),
    'ensure-owner' => ensureOwner(),
    'ensure-admin' => ensureAdmin(),
    'locale' => setUserLocale($argv[2] ?? '', $argv[3] ?? 'en'),
    'latest-otp' => latestOtp(),
    'totp' => totp($argv[2] ?? ''),
    default => fwrite(STDERR, "Unknown command\n"),
};

function seedPlatformAdmin(): void
{
    Artisan::call('identity:sync-permissions');
    (new PlanSeeder)->run();

    $email = 'platform.ms04@darsora.test';
    $existing = Tenancy::bypass(
        static fn (): ?User => User::query()->where('email', $email)->first(),
        'Look up MS-04 platform admin',
    );

    if ($existing instanceof User) {
        echo $email.PHP_EOL;

        return;
    }

    Tenancy::bypass(static function () use ($email): void {
        $role = Role::query()->withoutGlobalScopes()->where('slug', 'platform_super_admin')->firstOrFail();
        $encrypter = Fortify::currentEncrypter();
        $user = User::factory()->platformUser()->create([
            'name' => 'MS04 Platform Admin',
            'email' => $email,
            'password' => 'Password123!',
            'locale' => 'en',
            'must_change_password' => false,
            'two_factor_secret' => $encrypter->encrypt('JBSWY3DPEHPK3PXP'),
            'two_factor_recovery_codes' => $encrypter->encrypt(json_encode(['MS04RECOVERY1'], JSON_THROW_ON_ERROR)),
            'two_factor_confirmed_at' => now(),
        ]);

        PlatformUserRole::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'assigned_by' => $user->id,
            'reason' => 'MS-04 local walkthrough',
            'created_at' => now(),
        ]);
    }, 'Seed MS-04 platform admin');

    echo $email.PHP_EOL;
}

function setUserLocale(string $email, string $locale): void
{
    if (! in_array($locale, ['en', 'ur'], true) || $email === '') {
        fwrite(STDERR, "locale requires email and en|ur\n");
        exit(1);
    }

    $updated = Tenancy::bypass(
        static fn (): int => User::query()->where('email', $email)->update(['locale' => $locale]),
        'Set MS-04 walkthrough locale',
    );

    echo $updated.PHP_EOL;
}

function latestOtp(): void
{
    $path = storage_path('logs/dev-otp.log');
    if (! is_file($path)) {
        fwrite(STDERR, "dev-otp.log missing\n");
        exit(1);
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false || $lines === []) {
        fwrite(STDERR, "dev-otp.log empty\n");
        exit(1);
    }

    for ($index = count($lines) - 1; $index >= 0; $index--) {
        $decoded = json_decode((string) $lines[$index], true);
        if (! is_array($decoded) || ! isset($decoded['otp']) || ! is_string($decoded['otp'])) {
            continue;
        }
        if (preg_match('/^\d{6}$/', $decoded['otp']) === 1) {
            echo $decoded['otp'].PHP_EOL;

            return;
        }
    }

    fwrite(STDERR, "dev-otp.log has no numeric code\n");
    exit(1);
}

function totp(string $secret): void
{
    $secret = strtoupper(preg_replace('/\s+/', '', $secret) ?? '');
    if ($secret === '') {
        fwrite(STDERR, "totp requires a secret\n");
        exit(1);
    }

    echo (new Google2FA)->getCurrentOtp($secret).PHP_EOL;
}

function ensureAdmin(): void
{
    $email = 'platform.ms04@darsora.test';
    $updated = Tenancy::bypass(static function () use ($email): bool {
        $user = User::query()->where('email', $email)->first();
        if (! $user instanceof User) {
            return false;
        }

        $encrypter = Fortify::currentEncrypter();
        $user->forceFill([
            'password' => 'Password123!',
            'locale' => 'en',
            'must_change_password' => false,
            'two_factor_secret' => $encrypter->encrypt('JBSWY3DPEHPK3PXP'),
            'two_factor_recovery_codes' => $encrypter->encrypt(json_encode(['MS04RECOVERY1'], JSON_THROW_ON_ERROR)),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return true;
    }, 'Reset MS-04 platform admin for screenshot recapture');

    if (! $updated) {
        fwrite(STDERR, "platform.ms04@darsora.test is missing; run seed first\n");
        exit(1);
    }

    echo $email.PHP_EOL;
}

function ensureOwner(): void
{
    $email = 'owner.ms04@darsora.test';
    $updated = Tenancy::bypass(static function () use ($email): bool {
        $user = User::query()->where('email', $email)->first();
        if (! $user instanceof User) {
            return false;
        }

        $encrypter = Fortify::currentEncrypter();
        $user->forceFill([
            'password' => 'Password123!',
            'locale' => 'en',
            'must_change_password' => false,
            'two_factor_secret' => $encrypter->encrypt('JBSWY3DPEHPK3PXP'),
            'two_factor_recovery_codes' => $encrypter->encrypt(json_encode(['MS04OWNER1'], JSON_THROW_ON_ERROR)),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return true;
    }, 'Reset MS-04 owner for screenshot recapture');

    if (! $updated) {
        fwrite(STDERR, "owner.ms04@darsora.test is missing; run the full MS-04 capture first\n");
        exit(1);
    }

    echo $email.PHP_EOL;
}
