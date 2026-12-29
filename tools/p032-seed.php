<?php

declare(strict_types=1);

/**
 * Local-only seed for P03.2 walkthrough and screenshots.
 * Creates three EMPTY organizations with owners through ProvisionOrganization:
 *   - p032-a.darsora.test (single national school — Scenario A)
 *   - p032-b.darsora.test (national school with two branches — Scenario B)
 *   - p032-c.darsora.test (Cambridge school — Scenario A)
 *
 * Creates NO institutions, branches, levels, sessions, classes, or sections.
 * Everything after this runs through the UI with headless Chrome (tools/capture-p032.mjs).
 * Safe to run twice. Refuses to run in production.
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Laravel\Fortify\Fortify;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Models\User;
use Modules\Organization\Enums\OrganizationStatus;
use Modules\Organization\Models\Organization;
use Modules\Platform\Actions\ProvisionOrganization;
use Modules\Platform\Database\Seeders\PlanSeeder;
use Modules\Platform\Models\OrganizationDomain;
use Modules\Platform\Models\Plan;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (app()->environment('production')) {
    fwrite(STDERR, "Refusing to run tools/p032-seed.php in production.\n");
    exit(1);
}

Artisan::call('identity:sync-permissions');
(new PlanSeeder)->run();

$plan = Plan::query()->where('code', 'enterprise')->first()
    ?? Plan::query()->orderBy('id')->firstOrFail();

$platformActor = User::query()->whereNull('organization_id')->orderBy('id')->first();
if (! $platformActor instanceof User) {
    $platformActor = User::factory()->create([
        'organization_id' => null,
        'name' => 'P032 Local Admin',
        'email' => 'platform.p032@darsora.test',
        'password' => 'Password123!',
        'must_change_password' => false,
    ]);
}

$specs = [
    [
        'key' => 'a',
        'slug' => 'p032-a',
        'legal_name' => 'Al-Noor Public School',
        'display_name' => 'Al-Noor Public School',
        'display_name_ur' => 'النور پبلک اسکول',
        'owner_name' => 'Owner A',
        'owner_email' => 'owner.p032a@darsora.test',
        'owner_mobile' => '+923001110321',
        'recovery_code' => 'P032OWNERA',
    ],
    [
        'key' => 'b',
        'slug' => 'p032-b',
        'legal_name' => 'Horizon School Network',
        'display_name' => 'Horizon School Network',
        'display_name_ur' => 'ہورائزن اسکول نیٹ ورک',
        'owner_name' => 'Owner B',
        'owner_email' => 'owner.p032b@darsora.test',
        'owner_mobile' => '+923001110322',
        'recovery_code' => 'P032OWNERB',
    ],
    [
        'key' => 'c',
        'slug' => 'p032-c',
        'legal_name' => 'Crescent Grammar Academy',
        'display_name' => 'Crescent Grammar Academy',
        'display_name_ur' => 'کریسنٹ گرامر اکیڈمی',
        'owner_name' => 'Owner C',
        'owner_email' => 'owner.p032c@darsora.test',
        'owner_mobile' => '+923001110323',
        'recovery_code' => 'P032OWNERC',
    ],
];

$encrypter = Fortify::currentEncrypter();
$provision = app(ProvisionOrganization::class);
$out = [];

foreach ($specs as $spec) {
    $host = $spec['slug'].'.darsora.test';
    $domain = OrganizationDomain::query()->where('domain', $host)->first();

    if ($domain === null) {
        $org = $provision->execute(
            actorId: (int) $platformActor->id,
            legalName: $spec['legal_name'],
            displayName: $spec['display_name'],
            displayNameUr: $spec['display_name_ur'],
            status: OrganizationStatus::Active,
            timezone: 'Asia/Karachi',
            currency: 'PKR',
            defaultLocale: 'en',
            fiscalYearStartMonth: 7,
            address: 'Model Town',
            city: 'Lahore',
            phone: $spec['owner_mobile'],
            email: $spec['owner_email'],
            ntn: null,
            ownerName: $spec['owner_name'],
            ownerNameUr: null,
            ownerEmail: $spec['owner_email'],
            ownerMobile: $spec['owner_mobile'],
            ownerLocale: 'en',
            slug: $spec['slug'],
            planId: (int) $plan->id,
        );

        // Ensure local host resolves under *.darsora.test regardless of APP_DOMAIN config.
        OrganizationDomain::query()->where('organization_id', $org->id)->update(['domain' => $host]);
    } else {
        /** @var Organization $org */
        $org = Organization::query()->findOrFail($domain->organization_id);
    }

    Tenancy::actAs($org);
    $owner = User::query()->where('email', $spec['owner_email'])->firstOrFail();
    $owner->forceFill([
        'password' => 'Password123!',
        'locale' => 'en',
        'must_change_password' => false,
        'two_factor_secret' => $encrypter->encrypt('JBSWY3DPEHPK3PXP'),
        'two_factor_recovery_codes' => $encrypter->encrypt(json_encode([$spec['recovery_code']], JSON_THROW_ON_ERROR)),
        'two_factor_confirmed_at' => now(),
    ])->save();

    $out[$spec['key']] = [
        'host' => $host,
        'owner_email' => $owner->email,
        'recovery_code' => $spec['recovery_code'],
        'org_uuid' => $org->uuid,
    ];
}

echo json_encode($out, JSON_THROW_ON_ERROR).PHP_EOL;
