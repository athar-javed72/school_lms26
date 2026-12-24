<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Modules\Core\Data\ImportExport\ImportContext;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Contributions\UsersImportDefinition;
use Modules\Identity\Events\UserInvited;
use Modules\Identity\Models\User;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

it('validates mobile, username, branch code, missing identifiers, and warnings on users import rows', function (): void {
    $fixture = TwoTenantFixture::create();
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);
    $branch = $fixture->tenantA['branch1'];
    $actor = inTenant($fixture->orgA, fn () => actingAsRole('org_owner', $fixture->orgA, $branch));

    inTenant($fixture->orgA, function () use ($actor, $branch, $fixture): void {
        $branch->name_ur = 'اہم شاخ';
        $branch->save();

        $definition = app(UsersImportDefinition::class);
        $context = new ImportContext(
            organizationId: $fixture->orgA->id,
            branchId: $branch->id,
            userId: (int) $actor->id,
            importJobId: 101,
            importJobUuid: '01JTESTEDGE000000000000101',
        );

        expect($definition->descriptionKey())->toBe('identity::screens.imports.users.description')
            ->and($definition->supportsUpdateMode())->toBeFalse()
            ->and($definition->uniquenessKeys())->toHaveCount(3);

        // Missing all identifiers
        $noIdentifier = $definition->validateRow([
            'name' => 'No Identifier',
            'mobile' => '',
            'email' => '',
            'username' => '',
        ], $context);

        expect($noIdentifier->hasErrors())->toBeTrue()
            ->and(array_column($noIdentifier->errors, 'column'))->toContain('email');

        // Invalid mobile + invalid username + unknown branch
        $bad = $definition->validateRow([
            'name' => 'Bad User',
            'mobile' => 'abc-invalid',
            'email' => '',
            'username' => 'x!',
            'branch_code' => 'NO_SUCH_BRANCH',
            'role_slug' => '',
        ], $context);

        expect($bad->hasErrors())->toBeTrue()
            ->and($bad->hasWarnings())->toBeTrue()
            ->and(array_column($bad->errors, 'column'))->toContain('mobile', 'username', 'branch_code')
            ->and(array_column($bad->warnings, 'column'))->toContain('role_slug', 'email');

        // Also hits cached branch/role/actor lookups on a second call
        $validNoRole = $definition->validateRow([
            'name' => 'No Role User',
            'mobile' => '03005556677',
            'email' => '',
            'username' => 'norole_user',
            'branch_code' => $branch->code,
            'role_slug' => '',
        ], $context);

        expect($validNoRole->hasErrors())->toBeFalse()
            ->and($validNoRole->hasWarnings())->toBeTrue();

        // Urdu display labels populate for valid role and branch
        $urContext = new ImportContext(
            organizationId: $fixture->orgA->id,
            branchId: $branch->id,
            userId: (int) $actor->id,
            importJobId: 102,
            importJobUuid: '01JTESTEDGE000000000000102',
            locale: 'ur',
        );
        $urResult = $definition->validateRow([
            'name' => 'Urdu Row',
            'mobile' => '03005556678',
            'email' => 'urduedge@school.test',
            'branch_code' => $branch->code,
            'role_slug' => 'subject_teacher',
        ], $urContext);

        expect($urResult->hasErrors())->toBeFalse()
            ->and($urResult->displayData)->toHaveKeys(['branch_code', 'role_slug'])
            ->and($urResult->displayData['branch_code'])->toBe('اہم شاخ');
    });
});

it('detects existing email and username duplicates in the database and rejects invalid commit references', function (): void {
    Event::fake([UserInvited::class]);

    $fixture = TwoTenantFixture::create();
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);
    $branch = $fixture->tenantA['branch1'];
    $actor = inTenant($fixture->orgA, fn () => actingAsRole('org_owner', $fixture->orgA, $branch));

    inTenant($fixture->orgA, function () use ($actor, $branch, $fixture): void {
        User::factory()->inOrganization($fixture->orgA)->create([
            'email' => 'taken@school.test',
            'mobile_e164' => '+923007778899',
            'username' => 'taken_user',
        ]);

        $definition = app(UsersImportDefinition::class);
        $context = new ImportContext(
            organizationId: $fixture->orgA->id,
            branchId: $branch->id,
            userId: (int) $actor->id,
            importJobId: 202,
            importJobUuid: '01JTESTEDGE000000000000202',
        );

        $dupEmail = $definition->findDuplicate(['email' => 'TAKEN@school.test'], $context);
        expect($dupEmail)->not->toBeNull()->and($dupEmail->key)->toBe('email');

        $dupUsername = $definition->findDuplicate(['username' => 'TAKEN_USER'], $context);
        expect($dupUsername)->not->toBeNull()->and($dupUsername->key)->toBe('username');

        $dupMobile = $definition->findDuplicate(['mobile' => '+923007778899'], $context);
        expect($dupMobile)->not->toBeNull()->and($dupMobile->key)->toBe('mobile');

        expect($definition->findDuplicate([
            'email' => 'fresh@school.test',
            'mobile' => '+923001119999',
            'username' => 'fresh_user',
        ], $context))->toBeNull();

        expect(fn () => $definition->commitRow([
            'name' => 'Bad Branch Commit',
            'email' => 'bb@school.test',
            'branch_code' => 'MISSING_CODE',
        ], $context))->toThrow(DomainRuleViolation::class);

        expect(fn () => $definition->commitRow([
            'name' => 'Bad Role Commit',
            'email' => 'br@school.test',
            'role_slug' => 'missing_role',
            'branch_code' => $branch->code,
        ], $context))->toThrow(DomainRuleViolation::class);

        $invited = new UserInvited(
            organizationId: $fixture->orgA->id,
            userId: (int) $actor->id,
            userUuid: $actor->uuid,
            name: 'Staff Member',
            email: 'staff@school.test',
        );

        expect($invited->notificationPayload())->toHaveKeys(['name', 'login_url'])
            ->and($invited->notificationSource())->toBe(['type' => 'user', 'id' => (int) $actor->id]);

        // Test duplicate-branch-in-commit-without-role + afterCommitRow
        $created = $definition->commitRow([
            'name' => 'No Role Commit',
            'email' => 'nrc@school.test',
            'branch_code' => $branch->code,
        ], $context);
        $definition->afterCommitRow($created, ['name' => 'No Role Commit', 'email' => 'nrc@school.test'], $context);
        Event::assertDispatched(UserInvited::class);
    });
});
