<?php

declare(strict_types=1);

/**
 * Local-only seed for P03.1 verification and screenshots on ms04demo.darsora.test.
 * Applies academic templates to one national school and one Cambridge school,
 * and creates one planning session for each. Safe to run twice.
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Laravel\Fortify\Fortify;
use Modules\Academic\Actions\ApplyAcademicTemplate;
use Modules\Academic\Actions\CreateSession;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Services\SessionDefaultsResolver;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Actions\SeedRoleTemplatesForOrganization;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserRoleAssignment;
use Modules\Organization\Enums\InstitutionCurriculum;
use Modules\Organization\Enums\InstitutionType;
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

if (app()->environment('production')) {
    fwrite(STDERR, "Refusing to run tools/p031-seed.php in production.\n");
    exit(1);
}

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

$nationalInstitution = Institution::query()->where('name', 'MS04 National School')->first();
if (! $nationalInstitution instanceof Institution) {
    $nationalInstitution = Institution::factory()->create([
        'name' => 'MS04 National School',
        'name_ur' => 'ایم ایس 04 قومی اسکول',
        'type' => InstitutionType::School,
        'curriculum' => InstitutionCurriculum::National,
        'is_active' => true,
    ]);
}

$cambridgeInstitution = Institution::query()->where('name', 'MS04 Cambridge School')->first();
if (! $cambridgeInstitution instanceof Institution) {
    $cambridgeInstitution = Institution::factory()->create([
        'name' => 'MS04 Cambridge School',
        'name_ur' => 'ایم ایس 04 کیمبرج اسکول',
        'type' => InstitutionType::School,
        'curriculum' => InstitutionCurriculum::Cambridge,
        'is_active' => true,
    ]);
}

$branch = Branch::query()->orderBy('id')->first();
if (! $branch instanceof Branch) {
    $branch = Branch::factory()->forInstitution($nationalInstitution)->create([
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
$hasOwnerRole = UserRoleAssignment::query()
    ->where('user_id', $owner->id)
    ->where('role_id', $ownerRole->id)
    ->whereNull('ends_on')
    ->exists();

if (! $hasOwnerRole) {
    UserRoleAssignment::query()->create([
        'user_id' => $owner->id,
        'role_id' => $ownerRole->id,
        'scope_type' => ScopeType::Organization,
        'scope_id' => null,
        'visibility' => null,
        'starts_on' => now()->toDateString(),
        'ends_on' => null,
        'assigned_by' => $owner->id,
        'reason' => 'P03.1 local demo seed',
        'created_by' => $owner->id,
        'updated_by' => $owner->id,
    ]);
}

Tenancy::actAs($org, $branch);

$applier = app(ApplyAcademicTemplate::class);
$nationalResult = $applier->execute($nationalInstitution, InstitutionCurriculum::National, $owner->id);
$cambridgeResult = $applier->execute($cambridgeInstitution, InstitutionCurriculum::Cambridge, $owner->id);

$defaultsResolver = app(SessionDefaultsResolver::class);
$createSession = app(CreateSession::class);

$nationalSession = AcademicSession::query()
    ->where('institution_id', $nationalInstitution->id)
    ->where('track', AcademicTrack::National->value)
    ->where('name', '2026-2027')
    ->first();

if (! $nationalSession instanceof AcademicSession) {
    $dates = $defaultsResolver->resolveDates($nationalInstitution, AcademicTrack::National, 2026);
    $nationalSession = $createSession->execute($nationalInstitution, [
        'track' => AcademicTrack::National,
        'name' => '2026-2027',
        'starts_on' => $dates['starts_on'],
        'ends_on' => $dates['ends_on'],
        'admission_opens_on' => $dates['admission_opens_on'],
        'admission_closes_on' => $dates['admission_closes_on'],
        'promotion_date' => $dates['promotion_date'],
    ], $owner->id, 'P03.1 local demo planning session');
}

$cambridgeSession = AcademicSession::query()
    ->where('institution_id', $cambridgeInstitution->id)
    ->where('track', AcademicTrack::Cambridge->value)
    ->where('name', '2026-2027')
    ->first();

if (! $cambridgeSession instanceof AcademicSession) {
    $dates = $defaultsResolver->resolveDates($cambridgeInstitution, AcademicTrack::Cambridge, 2026);
    $cambridgeSession = $createSession->execute($cambridgeInstitution, [
        'track' => AcademicTrack::Cambridge,
        'name' => '2026-2027',
        'starts_on' => $dates['starts_on'],
        'ends_on' => $dates['ends_on'],
        'admission_opens_on' => $dates['admission_opens_on'],
        'admission_closes_on' => $dates['admission_closes_on'],
        'promotion_date' => $dates['promotion_date'],
    ], $owner->id, 'P03.1 local demo planning session');
}

$msciGroup = StudyGroup::query()->where('institution_id', $nationalInstitution->id)->where('code', 'MSCI')->firstOrFail();
$olvlGroup = StudyGroup::query()->where('institution_id', $cambridgeInstitution->id)->where('code', 'OLVL')->firstOrFail();
$alCsGroup = StudyGroup::query()->where('institution_id', $cambridgeInstitution->id)->where('code', 'AL_CS')->firstOrFail();

echo json_encode([
    'host' => 'ms04demo.darsora.test',
    'owner_email' => $owner->email,
    'national_institution_uuid' => $nationalInstitution->uuid,
    'cambridge_institution_uuid' => $cambridgeInstitution->uuid,
    'national_session_uuid' => $nationalSession->uuid,
    'cambridge_session_uuid' => $cambridgeSession->uuid,
    'msci_group_uuid' => $msciGroup->uuid,
    'olvl_group_uuid' => $olvlGroup->uuid,
    'alcs_group_uuid' => $alCsGroup->uuid,
    'national_created' => [
        'levels' => $nationalResult->levelsCreated,
        'progressions' => $nationalResult->progressionsCreated,
        'groups' => $nationalResult->groupsCreated,
        'group_levels' => $nationalResult->groupLevelsCreated,
        'buckets' => $nationalResult->bucketsCreated,
        'subjects' => $nationalResult->subjectsCreated,
        'mappings' => $nationalResult->mappingsCreated,
    ],
    'cambridge_created' => [
        'levels' => $cambridgeResult->levelsCreated,
        'progressions' => $cambridgeResult->progressionsCreated,
        'groups' => $cambridgeResult->groupsCreated,
        'group_levels' => $cambridgeResult->groupLevelsCreated,
        'buckets' => $cambridgeResult->bucketsCreated,
        'subjects' => $cambridgeResult->subjectsCreated,
        'mappings' => $cambridgeResult->mappingsCreated,
        'terminology_overridden' => $cambridgeResult->terminologyOverridden,
        'note' => $cambridgeResult->note,
    ],
], JSON_THROW_ON_ERROR).PHP_EOL;
