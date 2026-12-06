<?php

declare(strict_types=1);

namespace Modules\Settings\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Core\Tenancy\Tenancy;
use Modules\Settings\Actions\UpdateSetting;
use Modules\Settings\Enums\SettingScope;
use Modules\Settings\Models\Setting;
use Modules\Settings\Services\SettingResolver;

final class LanguageController extends Controller
{
    public function edit(SettingResolver $resolver): View
    {
        $this->authorize('updateLanguage', Setting::class);

        return view('settings::app.language.edit', [
            'locale' => $resolver->get('localization.default_locale', 'en'),
            'grouping' => $resolver->get('localization.number_grouping', 'international'),
            'dateFormat' => $resolver->get('localization.date_format', 'd M Y'),
            'currency' => $resolver->get('localization.currency_label', 'Rs'),
            'urduFont' => $resolver->get('localization.urdu_font', 'nastaliq'),
        ]);
    }

    public function update(Request $request, UpdateSetting $action): RedirectResponse
    {
        $this->authorize('updateLanguage', Setting::class);

        $data = $request->validate([
            'localization.default_locale' => ['required', 'in:en,ur'],
            'localization.number_grouping' => ['required', 'in:international,south_asian'],
            'localization.date_format' => ['required', 'in:d M Y,d/m/Y,Y-m-d'],
            'localization.currency_label' => ['required', 'string', 'max:12'],
            'localization.urdu_font' => ['required', 'in:nastaliq,naskh'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $userId = (int) $request->user()?->getAuthIdentifier();
        $organizationId = Tenancy::current()->requireOrganization();
        $reason = isset($data['reason']) && $data['reason'] !== '' ? (string) $data['reason'] : null;

        foreach ([
            'localization.default_locale',
            'localization.number_grouping',
            'localization.date_format',
            'localization.currency_label',
            'localization.urdu_font',
        ] as $key) {
            $action->execute($key, SettingScope::Organization, $organizationId, $request->input($key), $reason, $userId);
        }

        return redirect()
            ->route('app.settings.language.edit')
            ->with('toast', __('settings::screens.language.saved'));
    }
}
