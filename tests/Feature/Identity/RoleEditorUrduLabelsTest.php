<?php

declare(strict_types=1);

use Modules\Identity\Models\Permission;
use Modules\Identity\Models\Role;
use Modules\Identity\Queries\RolePermissionMatrixQuery;
use Modules\Identity\Support\PermissionRegistry;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

it('renders W-08 in Urdu without raw snake_case permission key segments', function (): void {
    $fixture = TwoTenantFixture::create();
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);

    $role = inTenant(
        $fixture->orgA,
        static fn (): Role => Role::query()->where('slug', 'class_teacher')->firstOrFail(),
    );

    $matrix = inTenant(
        $fixture->orgA,
        static fn (): array => app(RolePermissionMatrixQuery::class)->forRole($role),
    );

    app()->setLocale('ur');

    $html = view('identity::app.roles.edit', [
        'role' => $role,
        'matrix' => $matrix,
    ])->render();

    $visibleText = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $visibleText = preg_replace('/\s+/u', ' ', $visibleText) ?? $visibleText;

    expect($html)->not->toContain('uppercase')
        ->and($visibleText)->toContain(__('identity::screens.roles.sensitive_badge'))
        ->and($visibleText)->toContain(__('identity::screens.roles.org_scope_badge'))
        ->and($visibleText)->toContain(__('identity::screens.roles.legend'));

    $snakeCaseSegments = Permission::query()
        ->where('is_deprecated', false)
        ->get(['module', 'resource', 'action'])
        ->flatMap(static fn (Permission $permission): array => [
            $permission->resource,
            $permission->action,
        ])
        ->merge(PermissionRegistry::ALLOWED_ACTIONS)
        ->filter(static fn (string $segment): bool => str_contains($segment, '_'))
        ->unique()
        ->values()
        ->all();

    foreach ($snakeCaseSegments as $segment) {
        expect($visibleText)->not->toContain($segment, "Raw permission key segment [{$segment}] appeared in Urdu W-08 text.");
    }
});
