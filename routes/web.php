<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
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
use Modules\Identity\Models\User;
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
        ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class])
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
        ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class])
        ->name('dev.w08');

    Route::get('/_dev/p01.4', function (Request $request) {
        $locale = $request->query('locale', 'en');
        if (! in_array($locale, ['en', 'ur'], true)) {
            $locale = 'en';
        }

        app()->setLocale($locale);
        Carbon::setLocale($locale);

        $screen = (string) $request->query('screen', 'login');
        $allowed = [
            'login',
            'otp-request',
            'otp-verify',
            'password-request',
            'password-reset',
            'two-factor-challenge',
            'two-factor-qr',
            'two-factor-recovery',
        ];

        if (! in_array($screen, $allowed, true)) {
            abort(404);
        }

        $organization = Organization::query()->first();
        if ($organization === null) {
            $organization = Tenancy::bypass(
                static fn (): Organization => Organization::factory()->create([
                    'display_name' => 'P01.4 Screenshot School',
                ]),
                'Seed organization for P01.4 screenshot preview',
            );
        }

        Tenancy::actAs($organization);

        if (in_array($screen, ['two-factor-qr', 'two-factor-recovery'], true)) {
            app(SeedRoleTemplatesForOrganization::class)->execute($organization);
            Tenancy::actAs($organization);

            /** @var NavigationRegistry $navigation */
            $navigation = app(NavigationRegistry::class);
            if ($navigation->all() === []) {
                $navigation->addMany([
                    new NavigationItem('app', 'settings', 'identity::screens.two_factor.title', 'dev.p01_4', null, 'identity', 10, 'user'),
                ]);
            }

            $user = new User;
            $user->forceFill([
                'name' => 'Screenshot User',
                'locale' => $locale,
                'urdu_font' => 'nastaliq',
            ]);
            $user->two_factor_confirmed_at = null;
            $user->exists = true;
            $user->id = 1;

            $qrSvg = '<svg xmlns="http://www.w3.org/2000/svg" width="192" height="192"><rect width="192" height="192" fill="#fff"/><rect x="16" y="16" width="48" height="48" fill="#23272B"/><rect x="128" y="16" width="48" height="48" fill="#23272B"/><rect x="16" y="128" width="48" height="48" fill="#23272B"/><rect x="80" y="80" width="32" height="32" fill="#23272B"/></svg>';

            return view('identity::app.two-factor.edit', [
                'portal' => 'app',
                'user' => $user,
                'step' => $screen === 'two-factor-qr' ? 2 : 3,
                'qr' => $qrSvg,
                'secret' => 'ABCD EFGH IJKL',
                'recoveryCodes' => ['XXXX-AAAA', 'XXXX-BBBB', 'XXXX-CCCC', 'XXXX-DDDD'],
            ]);
        }

        if ($screen === 'login') {
            return view('identity::public.login', [
                'organizationName' => $organization->display_name,
                'platform' => false,
            ]);
        }

        if ($screen === 'otp-request') {
            return view('identity::public.otp-request');
        }

        if ($screen === 'otp-verify') {
            return view('identity::public.otp-verify', [
                'destination' => '+923001234567',
            ]);
        }

        if ($screen === 'password-request') {
            return view('identity::public.password-request');
        }

        if ($screen === 'password-reset') {
            return view('identity::public.password-reset', [
                'token' => 'screenshot-token',
            ]);
        }

        return view('identity::public.two-factor-challenge');
    })
        ->withoutMiddleware([PreventRequestForgery::class])
        ->name('dev.p01_4');
}
