<?php

declare(strict_types=1);

/**
 * SCR-IAM screens covered in P01.3 (DEC-241).
 *
 * @return list<array{
 *     id: string,
 *     route: string,
 *     permission: string|null,
 *     portal: string,
 *     release: string,
 *     method: string,
 *     route_params: callable(\Tests\Support\TwoTenantFixture): array<string, mixed>
 * }>
 */
return [
    [
        'id' => 'SCR-IAM-012',
        'route' => 'app.identity.users.index',
        'permission' => 'identity.user.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-IAM-013',
        'route' => 'app.identity.users.create',
        'permission' => 'identity.user.create',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-IAM-014',
        'route' => 'app.identity.users.show',
        'permission' => 'identity.user.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn (Tests\Support\TwoTenantFixture $fixture): array => [
            'user' => \Modules\Identity\Models\User::factory()->inOrganization($fixture->orgA)->create()->uuid,
        ],
    ],
    [
        'id' => 'SCR-IAM-015',
        'route' => 'app.identity.users.manage',
        'permission' => 'identity.user.manage',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'POST',
        'route_params' => static fn (Tests\Support\TwoTenantFixture $fixture): array => [
            'user' => \Modules\Identity\Models\User::factory()->inOrganization($fixture->orgA)->create()->uuid,
        ],
    ],
    [
        'id' => 'SCR-IAM-016',
        'route' => 'app.identity.users.deactivate',
        'permission' => 'identity.user.delete',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'POST',
        'route_params' => static fn (Tests\Support\TwoTenantFixture $fixture): array => [
            'user' => \Modules\Identity\Models\User::factory()->inOrganization($fixture->orgA)->create()->uuid,
        ],
    ],
    [
        'id' => 'SCR-IAM-018',
        'route' => 'app.identity.roles.index',
        'permission' => 'identity.role.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-IAM-019',
        'route' => 'app.identity.roles.edit',
        'permission' => 'identity.role.update',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn (Tests\Support\TwoTenantFixture $fixture): array => [
            'role' => \Modules\Identity\Models\Role::query()
                ->where('slug', 'vice_principal')
                ->value('uuid'),
        ],
    ],
    [
        'id' => 'SCR-IAM-020',
        'route' => 'app.identity.roles.create',
        'permission' => 'identity.role.create',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-IAM-021',
        'route' => 'app.identity.roles.reset',
        'permission' => 'identity.role.update',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'POST',
        'route_params' => static fn (Tests\Support\TwoTenantFixture $fixture): array => [
            'role' => \Modules\Identity\Models\Role::query()
                ->where('slug', 'vice_principal')
                ->value('uuid'),
        ],
    ],
    [
        'id' => 'SCR-IAM-022',
        'route' => 'app.identity.role_assignments.create',
        'permission' => 'identity.role_assignment.assign',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn (Tests\Support\TwoTenantFixture $fixture): array => [
            'user' => \Modules\Identity\Models\User::factory()->inOrganization($fixture->orgA)->create()->uuid,
        ],
    ],
    [
        'id' => 'SCR-IAM-023',
        'route' => 'app.identity.permission_overrides.index',
        'permission' => 'identity.permission_override.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-IAM-024',
        'route' => 'app.identity.effective_permissions.show',
        'permission' => 'identity.effective_permission.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn (Tests\Support\TwoTenantFixture $fixture): array => [
            'user' => \Modules\Identity\Models\User::factory()->inOrganization($fixture->orgA)->create()->uuid,
        ],
    ],
    [
        'id' => 'SCR-IAM-025',
        'route' => 'app.identity.sessions_admin.index',
        'permission' => 'identity.session.manage',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
    [
        'id' => 'SCR-IAM-026',
        'route' => 'app.identity.trusted_devices.index',
        'permission' => 'identity.trusted_device.view',
        'portal' => 'app',
        'release' => 'R1',
        'method' => 'GET',
        'route_params' => static fn () => [],
    ],
];