<?php

declare(strict_types=1);

namespace Modules\Settings\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Settings\Actions\SaveTerminologyOverride;
use Modules\Settings\Models\Setting;
use Modules\Settings\Models\TranslationOverride;

final class TerminologyController extends Controller
{
    public function index(): View
    {
        $this->authorize('updateTerminology', Setting::class);

        $english = trans('terms', [], 'en');
        if (! is_array($english)) {
            $english = [];
        }

        $overrides = TranslationOverride::query()->orderBy('translation_key')->get();
        $rows = [];
        foreach ($english as $key => $label) {
            $full = 'terms.'.$key;
            $rows[] = [
                'key' => $full,
                'english' => $label,
                'urdu' => trans('terms.'.$key, [], 'ur'),
                'override_en' => $overrides->first(fn ($row) => $row->translation_key === $full && $row->locale === 'en')?->value,
                'override_ur' => $overrides->first(fn ($row) => $row->translation_key === $full && $row->locale === 'ur')?->value,
            ];
        }

        return view('settings::app.terminology.index', [
            'rows' => $rows,
            'previewKey' => old('translation_key'),
            'previewValue' => old('value'),
        ]);
    }

    public function update(Request $request, SaveTerminologyOverride $action): RedirectResponse
    {
        $this->authorize('updateTerminology', Setting::class);

        $data = $request->validate([
            'locale' => ['required', 'in:en,ur'],
            'translation_key' => ['required', 'string', 'max:191'],
            'value' => ['required', 'string', 'max:500'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        if ($request->boolean('preview')) {
            return redirect()
                ->route('app.settings.terminology.index')
                ->withInput($data);
        }

        $userId = (int) $request->user()?->getAuthIdentifier();
        $action->execute(
            locale: (string) $data['locale'],
            key: (string) $data['translation_key'],
            value: (string) $data['value'],
            userId: $userId,
            reason: isset($data['reason']) && $data['reason'] !== '' ? (string) $data['reason'] : null,
        );

        return redirect()
            ->route('app.settings.terminology.index')
            ->with('toast', __('settings::screens.terminology.saved'));
    }
}
