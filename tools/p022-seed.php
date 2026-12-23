<?php

declare(strict_types=1);

/**
 * Seed ms04demo for P02.2 screenshots (SCR-NTF-001, 002, 004, 007) and local SMS capture.
 * Prints JSON: { host, admin_email, provider_uuid }
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Actions\SeedRoleTemplatesForOrganization;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserRoleAssignment;
use Modules\Notification\Enums\NotificationChannel;
use Modules\Notification\Models\NotificationProvider;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Institution;
use Modules\Organization\Models\Organization;
use Modules\Platform\Database\Seeders\PlanSeeder;
use Modules\Platform\Enums\SubscriptionStatus;
use Modules\Platform\Models\OrganizationDomain;
use Modules\Platform\Models\OrganizationSubscription;
use Modules\Platform\Models\Plan;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

Artisan::call('identity:sync-permissions');
(new PlanSeeder)->run();

$capturePort = getenv('P022_SMS_PORT') ?: '8025';
$domain = OrganizationDomain::query()->where('domain', 'ms04demo.darsora.test')->first();
if ($domain === null) {
    $org = Organization::factory()->create([
        'slug' => 'ms04demo',
        'legal_name' => 'MS04 Academy',
        'display_name' => 'MS04 Academy',
        'display_name_ur' => 'ایم ایس 04 اکیڈمی',
        'timezone' => 'Asia/Karachi',
        'default_locale' => 'en',
    ]);

    $domain = OrganizationDomain::factory()->create([
        'organization_id' => $org->id,
        'domain' => 'ms04demo.darsora.test',
        'is_primary' => true,
    ]);

    $plan = Plan::query()->where('code', 'enterprise')->first()
        ?? Plan::query()->orderBy('id')->firstOrFail();

    OrganizationSubscription::query()->create([
        'organization_id' => $org->id,
        'plan_id' => $plan->id,
        'status' => SubscriptionStatus::Active,
        'starts_on' => now()->toDateString(),
        'ends_on' => null,
    ]);
} else {
    /** @var Organization $org */
    $org = Organization::query()->findOrFail($domain->organization_id);
}

Tenancy::actAs($org);
app(SeedRoleTemplatesForOrganization::class)->execute($org);
Artisan::call('identity:sync-permissions');
Tenancy::actAs($org);

/** @var Branch|null $branch */
$branch = Branch::query()->orderBy('id')->first();
if ($branch === null) {
    $institution = Institution::factory()->create([
        'name' => 'MS04 Main Campus',
    ]);
    $branch = Branch::factory()->forInstitution($institution)->create([
        'code' => 'MS04-B1',
        'name' => 'MS04 Branch 1',
    ]);
}

Tenancy::actAs($org, $branch);

$encrypter = Fortify::currentEncrypter();
$admin = ensureNotificationAdmin(
    org: $org,
    branch: $branch,
    email: 'admin.ms04@darsora.test',
    name: 'MS04 Admin',
    encrypter: $encrypter,
    recovery: 'MS04ADMIN1',
);

// Ensure an unread and a read in-app notification exist for SCR-NTF-001.
$existingUnread = DatabaseNotification::query()
    ->where('organization_id', $org->id)
    ->where('notifiable_id', $admin->id)
    ->whereNull('read_at')
    ->count();

if ($existingUnread === 0) {
    DatabaseNotification::query()->create([
        'id' => (string) Str::uuid(),
        'organization_id' => $org->id,
        'type' => 'approval.daily_digest',
        'notifiable_type' => 'user',
        'notifiable_id' => $admin->id,
        'data' => [
            'title' => 'Approvals waiting for you',
            'body' => 'You have 4 approval requests waiting for your decision.',
            'url' => '/app/approval/inbox',
            'event_key' => 'approval.daily_digest',
        ],
        'read_at' => null,
    ]);
}

// Configure local capture SMS provider for SCR-NTF-006 / SCR-NTF-007.
$provider = NotificationProvider::query()
    ->where('channel', NotificationChannel::Sms->value)
    ->where('name', 'Local Capture SMS')
    ->first();

$credentials = [
    'method' => 'POST',
    'url' => "http://127.0.0.1:{$capturePort}/send",
    'format' => 'json',
    'auth' => ['type' => 'none'],
    'fields' => ['to' => 'to', 'body' => 'body', 'sender' => 'sender', 'unicode' => 'unicode'],
    'unicode_values' => ['true' => '1', 'false' => '0'],
    'to_format' => 'e164',
    'success' => ['http_status' => [200], 'json_path' => 'status', 'equals' => ['OK']],
    'message_id_path' => 'message_id',
];

if ($provider === null) {
    $provider = NotificationProvider::query()->create([
        'channel' => NotificationChannel::Sms->value,
        'driver' => 'http',
        'name' => 'Local Capture SMS',
        'credentials' => $credentials,
        'sender_id' => 'DARSORA',
        'is_primary' => true,
        'is_fallback' => false,
        'is_active' => true,
        'created_by' => $admin->id,
        'updated_by' => $admin->id,
    ]);
} else {
    $provider->forceFill([
        'credentials' => $credentials,
        'is_primary' => true,
        'is_active' => true,
        'updated_by' => $admin->id,
    ])->save();
}

echo json_encode([
    'host' => 'ms04demo.darsora.test',
    'admin_email' => $admin->email,
    'provider_uuid' => $provider->uuid,
], JSON_THROW_ON_ERROR).PHP_EOL;

/**
 * @param  Encrypter  $encrypter
 */
function ensureNotificationAdmin(
    Organization $org,
    Branch $branch,
    string $email,
    string $name,
    mixed $encrypter,
    string $recovery,
): User {
    $user = User::query()->where('email', $email)->first();
    if (! $user instanceof User) {
        $user = User::factory()->inOrganization((int) $org->id)->create([
            'name' => $name,
            'email' => $email,
            'mobile_e164' => '+923001234567',
            'password' => 'Password123!',
            'locale' => 'en',
            'must_change_password' => false,
            'preferred_branch_id' => $branch->id,
        ]);
    }

    $user->forceFill([
        'mobile_e164' => '+923001234567',
        'password' => 'Password123!',
        'locale' => 'en',
        'must_change_password' => false,
        'preferred_branch_id' => $branch->id,
        'two_factor_secret' => $encrypter->encrypt('JBSWY3DPEHPK3PXP'),
        'two_factor_recovery_codes' => $encrypter->encrypt(json_encode([$recovery], JSON_THROW_ON_ERROR)),
        'two_factor_confirmed_at' => now(),
    ])->save();

    $role = Role::query()->where('slug', 'org_admin')->firstOrFail();
    $exists = UserRoleAssignment::query()
        ->where('user_id', $user->id)
        ->where('role_id', $role->id)
        ->whereNull('ends_on')
        ->exists();

    if (! $exists) {
        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'scope_type' => ScopeType::Organization,
            'scope_id' => null,
            'visibility' => null,
            'starts_on' => now()->toDateString(),
            'ends_on' => null,
            'assigned_by' => $user->id,
            'reason' => 'P02.2 screenshot seed',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
    }

    return $user->fresh() ?? $user;
}
