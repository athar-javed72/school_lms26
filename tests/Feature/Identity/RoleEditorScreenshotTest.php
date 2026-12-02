<?php

declare(strict_types=1);

use Modules\Identity\Actions\SeedRoleTemplatesForOrganization;
use Modules\Identity\Models\Role;
use Modules\Identity\Queries\RolePermissionMatrixQuery;
use Tests\Support\TwoTenantFixture;

it('captures W-08 role editor HTML in English and Urdu', function (): void {
    $this->artisan('identity:sync-permissions')->assertSuccessful();

    $fixture = TwoTenantFixture::create();
    app(SeedRoleTemplatesForOrganization::class)->execute($fixture->orgA);

    $role = inTenant($fixture->orgA, static fn (): Role => Role::query()->where('slug', 'class_teacher')->firstOrFail());
    $matrix = inTenant($fixture->orgA, static fn (): array => app(RolePermissionMatrixQuery::class)->forRole($role));

    $dir = base_path('docs/agent/reports/screenshots');
    if (! is_dir($dir)) {
        mkdir($dir, 0777, true);
    }

    foreach (['en', 'ur'] as $locale) {
        app()->setLocale($locale);

        $html = view('identity::app.roles.edit', [
            'role' => $role,
            'matrix' => $matrix,
            'isLocked' => $role->is_locked,
        ])->render();

        $path = "{$dir}/P01.3-w08-{$locale}.html";
        file_put_contents($path, $html);

        expect($html)->toContain($role->localizedName())
            ->and($html)->toContain((string) __('identity::screens.roles.save'))
            ->and(is_file($path))->toBeTrue()
            ->and(strlen($html))->toBeGreaterThan(500);
    }
});
