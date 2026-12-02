<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Modules\Core\Contracts\Navigation\NavigationItem;
use Modules\Core\Contracts\Navigation\NavigationRegistry;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Actions\SeedRoleTemplatesForOrganization;
use Modules\Identity\Models\Role;
use Modules\Identity\Queries\RolePermissionMatrixQuery;
use Modules\Organization\Models\Organization;

Route::redirect('/', '/login');

if (app()->environment('local')) {
    Route::get('/_dev/ui', function (Request $request) {
        $locale = $request->query('locale', 'en');
        if (! in_array($locale, ['en', 'ur'], true)) {
            $locale = 'en';
        }

        app()->setLocale($locale);
        Carbon::setLocale($locale);

        /** @var NavigationRegistry $navigation */
        $navigation = app(NavigationRegistry::class);
        if ($navigation->all() === []) {
            $navigation->addMany([
                new NavigationItem('app', 'home', 'ui.nav_groups.home', 'dev.ui_gallery', null, 'core', 1, 'layout-dashboard'),
                new NavigationItem('app', 'students', 'ui.nav_groups.students', 'dev.ui_gallery', null, 'core', 10, 'graduation-cap'),
                new NavigationItem('app', 'academics', 'ui.nav_groups.academics', 'dev.ui_gallery', null, 'core', 20, 'book-open'),
                new NavigationItem('app', 'finance', 'ui.nav_groups.finance', 'dev.ui_gallery', null, 'core', 30, 'receipt'),
                new NavigationItem('app', 'settings', 'ui.nav_groups.settings', 'dev.ui_gallery', null, 'core', 40, 'settings'),
            ]);
        }

        return view('dev.ui-gallery', [
            'urduFont' => $request->query('font', 'nastaliq') === 'naskh' ? 'naskh' : 'nastaliq',
        ]);
    })
        ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, ValidateCsrfToken::class])
        ->name('dev.ui_gallery');

    Route::get('/_dev/w08', function (Request $request) {
        $locale = $request->query('locale', 'en');
        if (! in_array($locale, ['en', 'ur'], true)) {
            $locale = 'en';
        }

        app()->setLocale($locale);
        Carbon::setLocale($locale);

        $organization = Organization::query()->first();
        if ($organization === null) {
            $organization = Tenancy::bypass(
                static fn (): Organization => Organization::factory()->create([
                    'display_name' => 'W08 Screenshot School',
                ]),
                'Seed organization for W-08 screenshot preview',
            );
        }

        Tenancy::actAs($organization);
        app(SeedRoleTemplatesForOrganization::class)->execute($organization);
        Tenancy::actAs($organization);

        $role = Role::query()->where('slug', 'class_teacher')->firstOrFail();
        $matrix = app(RolePermissionMatrixQuery::class)->forRole($role);

        /** @var NavigationRegistry $navigation */
        $navigation = app(NavigationRegistry::class);
        if ($navigation->all() === []) {
            $navigation->addMany([
                new NavigationItem('app', 'settings', 'identity::navigation.roles', 'dev.w08', null, 'identity', 220, 'shield'),
            ]);
        }

        return view('identity::app.roles.edit', [
            'role' => $role,
            'matrix' => $matrix,
        ]);
    })
        ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, ValidateCsrfToken::class])
        ->name('dev.w08');
}
