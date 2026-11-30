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
}
