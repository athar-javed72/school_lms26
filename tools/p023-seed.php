<?php

declare(strict_types=1);

/**
 * Seed ms04demo for P02.3 local end-to-end verification and screenshots.
 * Prints JSON: { host, owner_email, branch_code }
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Laravel\Fortify\Fortify;
use Modules\Audit\Models\AuditLog;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Actions\SeedRoleTemplatesForOrganization;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserRoleAssignment;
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

    OrganizationDomain::factory()->create([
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

$branch = Branch::query()->orderBy('id')->first();
if ($branch === null) {
    $institution = Institution::factory()->create(['name' => 'MS04 Main Campus']);
    $branch = Branch::factory()->forInstitution($institution)->create([
        'code' => 'MS04-B1',
        'name' => 'MS04 Branch 1',
    ]);
}

Tenancy::actAs($org, $branch);

$encrypter = Fortify::currentEncrypter();
$email = 'owner.ms04@darsora.test';
$owner = User::query()->where('email', $email)->first();

if (! $owner instanceof User) {
    $owner = User::factory()->inOrganization((int) $org->id)->create([
        'name' => 'MS04 Owner',
        'email' => $email,
        'mobile_e164' => '+923001112233',
        'password' => 'Password123!',
        'locale' => 'en',
        'must_change_password' => false,
        'preferred_branch_id' => $branch->id,
    ]);
}

$owner->forceFill([
    'password' => 'Password123!',
    'locale' => 'en',
    'must_change_password' => false,
    'preferred_branch_id' => $branch->id,
    'two_factor_secret' => $encrypter->encrypt('JBSWY3DPEHPK3PXP'),
    'two_factor_recovery_codes' => $encrypter->encrypt(json_encode(['MS04OWNER1'], JSON_THROW_ON_ERROR)),
    'two_factor_confirmed_at' => now(),
])->save();

$ownerRole = Role::query()->where('slug', 'org_owner')->firstOrFail();
$exists = UserRoleAssignment::query()
    ->where('user_id', $owner->id)
    ->where('role_id', $ownerRole->id)
    ->whereNull('ends_on')
    ->exists();

if (! $exists) {
    UserRoleAssignment::query()->create([
        'user_id' => $owner->id,
        'role_id' => $ownerRole->id,
        'scope_type' => ScopeType::Organization,
        'scope_id' => null,
        'visibility' => null,
        'starts_on' => now()->toDateString(),
        'ends_on' => null,
        'assigned_by' => $owner->id,
        'reason' => 'P02.3 screenshot seed',
        'created_by' => $owner->id,
        'updated_by' => $owner->id,
    ]);
}

// Seed a sample masked audit entry with formula trigger for export demo.
AuditLog::query()->create([
    'uuid' => '01JDEMO0000000000000000023',
    'organization_id' => $org->id,
    'user_id' => $owner->id,
    'action' => 'settings.demo.updated',
    'module' => 'settings',
    'reason' => 'P02.3 export verification',
    'old_values' => ['cnic' => '***'],
    'new_values' => ['cnic' => '***'],
    'created_at' => now('UTC'),
]);

echo json_encode([
    'host' => 'ms04demo.darsora.test',
    'owner_email' => $owner->email,
    'branch_code' => $branch->code,
], JSON_THROW_ON_ERROR).PHP_EOL;
