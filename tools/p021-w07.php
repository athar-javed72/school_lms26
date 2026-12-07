<?php

declare(strict_types=1);

/**
 * Seed a pending period_unlock request on ms04demo for W-07 screenshots.
 * Prints JSON: { host, path, principal_email, request_uuid }
 */

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Support\Facades\Artisan;
use Laravel\Fortify\Fortify;
use Modules\Approval\Actions\SubmitApprovalRequest;
use Modules\Approval\Enums\ApprovalRequestStatus;
use Modules\Approval\Models\ApprovalRequest;
use Modules\Core\Enums\PeriodLockModule;
use Modules\Core\Enums\PeriodLockStatus;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Models\PeriodLock;
use Modules\Core\Services\PeriodLockService;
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

$accountant = ensureUserWithRole(
    org: $org,
    branch: $branch,
    email: 'accountant.ms04@darsora.test',
    name: 'MS04 Accountant',
    roleSlug: 'accountant',
    encrypter: $encrypter,
    recovery: 'MS04ACCT1',
);

$principal = ensureUserWithRole(
    org: $org,
    branch: $branch,
    email: 'principal.ms04@darsora.test',
    name: 'MS04 Principal',
    roleSlug: 'principal',
    encrypter: $encrypter,
    recovery: 'MS04PRIN1',
);

Tenancy::current()->userId = (int) $accountant->id;

$start = CarbonImmutable::now()->startOfMonth()->toDateString();
$end = CarbonImmutable::now()->endOfMonth()->toDateString();

$locks = app(PeriodLockService::class);
$existing = PeriodLock::query()
    ->where('module', PeriodLockModule::Attendance->value)
    ->where('branch_key', $branch->id)
    ->whereDate('period_start', $start)
    ->first();

if ($existing === null || $existing->status !== PeriodLockStatus::Locked) {
    $lock = $locks->lock(
        PeriodLockModule::Attendance,
        (int) $branch->id,
        $start,
        $end,
        (int) $accountant->id,
        'P02.1 W-07 screenshot seed',
    );
} else {
    $lock = $existing;
}

/** @var ApprovalRequest|null $pending */
$pending = ApprovalRequest::query()
    ->where('request_type', 'period_unlock')
    ->where('status', ApprovalRequestStatus::Pending->value)
    ->where('subject_type', 'period_lock')
    ->where('subject_id', $lock->id)
    ->latest('id')
    ->first();

if ($pending === null) {
    $pending = app(SubmitApprovalRequest::class)->execute(
        requester: $accountant,
        requestType: 'period_unlock',
        payload: [
            'module' => PeriodLockModule::Attendance->value,
            'period_lock_uuid' => $lock->uuid,
            'period_start' => $start,
            'period_end' => $end,
            'duration_days' => 3,
            'reason' => 'Need a short window to correct attendance for W-07 screenshots',
        ],
        title: 'Unlock attendance period',
        description: 'P02.1 W-07 walkthrough',
        branchId: (int) $branch->id,
        subjectType: 'period_lock',
        subjectId: (int) $lock->id,
        subjectVersion: $lock->updated_at?->format('Y-m-d H:i:s'),
    );
}

echo json_encode([
    'host' => 'ms04demo.darsora.test',
    'path' => '/app/approval/requests/'.$pending->uuid,
    'principal_email' => $principal->email,
    'request_uuid' => $pending->uuid,
], JSON_THROW_ON_ERROR).PHP_EOL;

/**
 * @param  Encrypter  $encrypter
 */
function ensureUserWithRole(
    Organization $org,
    Branch $branch,
    string $email,
    string $name,
    string $roleSlug,
    mixed $encrypter,
    string $recovery,
): User {
    $user = User::query()->where('email', $email)->first();
    if (! $user instanceof User) {
        $user = User::factory()->inOrganization((int) $org->id)->create([
            'name' => $name,
            'email' => $email,
            'password' => 'Password123!',
            'locale' => 'en',
            'must_change_password' => false,
            'preferred_branch_id' => $branch->id,
        ]);
    }

    $user->forceFill([
        'password' => 'Password123!',
        'locale' => 'en',
        'must_change_password' => false,
        'preferred_branch_id' => $branch->id,
        'two_factor_secret' => $encrypter->encrypt('JBSWY3DPEHPK3PXP'),
        'two_factor_recovery_codes' => $encrypter->encrypt(json_encode([$recovery], JSON_THROW_ON_ERROR)),
        'two_factor_confirmed_at' => now(),
    ])->save();

    $role = Role::query()->where('slug', $roleSlug)->firstOrFail();
    $exists = UserRoleAssignment::query()
        ->where('user_id', $user->id)
        ->where('role_id', $role->id)
        ->whereNull('ends_on')
        ->exists();

    if (! $exists) {
        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'scope_type' => ScopeType::Branch,
            'scope_id' => $branch->id,
            'visibility' => null,
            'starts_on' => now()->toDateString(),
            'ends_on' => null,
            'assigned_by' => $user->id,
            'reason' => 'P02.1 W-07 seed',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
    }

    return $user->fresh() ?? $user;
}
