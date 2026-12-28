<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Blade;
use Modules\Core\Contracts\Navigation\NavigationItem;
use Modules\Core\Contracts\Navigation\NavigationRegistry;
use Modules\Core\Support\StatusTone;

it('renders every x-ui component with required props', function (): void {
    $renders = [
        Blade::render('<x-ui.button>Save</x-ui.button>'),
        Blade::render('<x-ui.label for="f1" :required="true">Name</x-ui.label>'),
        Blade::render('<x-ui.input name="cnic" type="password" />'),
        Blade::render('<x-ui.field label="CNIC" for="cnic" help="Help text" error="Invalid"><x-ui.input name="cnic" :invalid="true" /></x-ui.field>'),
        Blade::render('<x-ui.card title="Summary">Body</x-ui.card>'),
        Blade::render('<x-ui.table caption="Students"><tr><td>Ayesha</td></tr></x-ui.table>'),
        Blade::render('<x-ui.modal title="Details">Modal body</x-ui.modal>'),
        Blade::render('<x-ui.confirm-dialog :level="3" title="Cancel 214?" confirmText="214" />'),
        Blade::render('<x-ui.toast tone="success" message="Saved." />'),
        Blade::render('<x-ui.breadcrumb :items="[[\'label\' => \'Home\', \'href\' => \'/\'], [\'label\' => \'Students\']]" />'),
        Blade::render('<x-ui.page-header title="Students" subtitle="All active students" />'),
        Blade::render('<x-ui.empty-state variant="filtered" />'),
        Blade::render('<x-ui.alert tone="warning" title="Careful">Check dates.</x-ui.alert>'),
        Blade::render('<x-ui.banner tone="all-branches" />'),
        Blade::render('<x-ui.badge :count="7" tone="primary" />'),
        Blade::render('<x-ui.status-pill status="paid" />'),
        Blade::render('<x-ui.skeleton shape="row" :lines="2" />'),
        Blade::render('<x-ui.loading label="Working" />'),
        Blade::render('<x-ui.icon name="check-circle" />'),
        Blade::render('<x-ui.money amount="8500.50" />'),
        Blade::render('<x-ui.date value="2026-11-24 09:05:00" format="datetime" />'),
    ];

    foreach ($renders as $html) {
        expect(trim($html))->not->toBeEmpty();
    }
});

it('renders disabled button with visible reason and tooltip', function (): void {
    $html = Blade::render('<x-ui.button variant="secondary" :disabled="true" reason="Locked: November attendance is closed">Edit</x-ui.button>');

    expect($html)->toContain('disabled')
        ->and($html)->toContain('aria-disabled="true"')
        ->and($html)->toContain('Locked: November attendance is closed');
});

it('renders text and inline svg icon for every mapped status in StatusTone', function (): void {
    foreach (StatusTone::mappedKeys() as $statusKey) {
        $resolved = StatusTone::resolve($statusKey);
        $html = Blade::render('<x-ui.status-pill :status="$status" />', ['status' => $statusKey]);

        expect($html)->toContain('<svg')
            ->and($html)->toContain($resolved['label']);
    }
});

it('mirrors directional icons in RTL and keeps clocks and checkmarks unmirrored', function (): void {
    $chevron = Blade::render('<x-ui.icon name="chevron-right" />');
    $logout = Blade::render('<x-ui.icon name="log-out" />');
    $clock = Blade::render('<x-ui.icon name="clock" />');
    $check = Blade::render('<x-ui.icon name="check-circle" />');

    expect($chevron)->toContain('rtl:-scale-x-100')
        ->and($chevron)->toContain('aria-hidden="true"')
        ->and($logout)->toContain('rtl:-scale-x-100')
        ->and($clock)->not->toContain('rtl:-scale-x-100')
        ->and($check)->not->toContain('rtl:-scale-x-100');
});

it('renders Urdu date, datetime, and time RTL-isolated while keeping compact dates, money, and @number LTR-isolated', function (): void {
    app()->setLocale('ur');
    Carbon::setLocale('ur');

    $moneyHtml = Blade::render('<x-ui.money amount="8500.00" />');
    $negativeMoneyHtml = Blade::render('<x-ui.money amount="-500.00" />');
    $paisaMoneyHtml = Blade::render('<x-ui.money amount="8500.50" />');
    $dateHtml = Blade::render('<x-ui.date value="2026-11-24 09:05:00" format="date" />');
    $dateTimeHtml = Blade::render('<x-ui.date value="2026-11-24 09:05:00" format="datetime" />');
    $timeHtml = Blade::render('<x-ui.date value="2026-11-24 09:05:00" format="time" />');
    $compactDateHtml = Blade::render('<x-ui.date value="2026-11-24 09:05:00" format="compact" />');
    $numberHtml = Blade::render('@number(12500)');

    expect($moneyHtml)->toContain('<bdi dir="ltr"')
        ->and($moneyHtml)->toContain('Rs 8,500')
        ->and($moneyHtml)->not->toContain('Rs 8,500.00')
        ->and($negativeMoneyHtml)->toContain('-Rs 500')
        ->and($paisaMoneyHtml)->toContain('Rs 8,500.50')
        ->and($dateHtml)->toContain('<bdi dir="rtl"')
        ->and($dateHtml)->toContain('24 نومبر 2026')
        ->and($dateTimeHtml)->toContain('<bdi dir="rtl"')
        ->and($dateTimeHtml)->toContain('24 نومبر 2026')
        ->and($timeHtml)->toContain('<bdi dir="rtl"')
        ->and($compactDateHtml)->toContain('<bdi dir="ltr"')
        ->and($compactDateHtml)->toContain('24/11/2026')
        ->and($numberHtml)->toContain('<bdi dir="ltr"')
        ->and($numberHtml)->toContain('12,500');
});

it('sets lang, dir, Urdu font, nonce, skip link, banner slot, and NavigationRegistry items on layouts', function (): void {
    /** @var NavigationRegistry $registry */
    $registry = app(NavigationRegistry::class);
    $registry->add(new NavigationItem(
        portal: 'app',
        group: 'home',
        labelKey: 'ui.nav_groups.home',
        route: 'up',
        permission: null,
        moduleKey: 'core',
        sortOrder: 1,
        icon: 'layout-dashboard',
    ));

    app()->setLocale('en');
    $appEn = Blade::render('@component(\'layouts.app\', [\'title\' => \'Dashboard\']) @slot(\'banner\')<x-ui.banner tone="impersonation" />@endslot Hello @endcomponent');

    expect($appEn)->toContain('<html lang="en" dir="ltr" data-urdu-font="nastaliq">')
        ->and($appEn)->toContain('nonce="')
        ->and($appEn)->toContain('Skip to main content')
        ->and($appEn)->toContain('Support session active')
        ->and($appEn)->toContain('Home');

    app()->setLocale('ur');
    $guardianUr = Blade::render('@component(\'layouts.guardian\', [\'title\' => \'Guardian\', \'urduFont\' => \'naskh\']) Content @endcomponent');
    $studentUr = Blade::render('@component(\'layouts.student\', [\'title\' => \'Student\']) Content @endcomponent');
    $platformUr = Blade::render('@component(\'layouts.platform\', [\'title\' => \'Platform\']) Content @endcomponent');
    $publicEn = Blade::render('@component(\'layouts.public\', [\'title\' => \'Public\']) Content @endcomponent');
    $printEn = Blade::render('@component(\'layouts.print\', [\'title\' => \'Print\']) Content @endcomponent');
    $authEn = Blade::render('@component(\'layouts.auth\', [\'title\' => \'Sign in\']) Form @endcomponent');

    expect($guardianUr)->toContain('<html lang="ur" dir="rtl" data-urdu-font="naskh">')
        ->and($studentUr)->toContain('<html lang="ur" dir="rtl"')
        ->and($platformUr)->toContain('bg-platform-bar')
        ->and($platformUr)->toContain(__('ui.platform_badge'))
        ->and($publicEn)->toContain('id="main-content"')
        ->and($printEn)->toContain('id="main-content"')
        ->and($authEn)->toContain('bg-accent');
});

it('never registers the local UI gallery route outside the local environment', function (): void {
    $this->get('/_dev/ui')->assertStatus(404);
});
