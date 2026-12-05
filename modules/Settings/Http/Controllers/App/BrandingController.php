<?php

declare(strict_types=1);

namespace Modules\Settings\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Core\Models\StoredFile;
use Modules\Core\Tenancy\Tenancy;
use Modules\Settings\Actions\SaveBranding;
use Modules\Settings\Models\Setting;
use Modules\Settings\Services\BrandingService;
use Modules\Settings\Services\SettingResolver;

final class BrandingController extends Controller
{
    public function edit(SettingResolver $resolver, BrandingService $branding): View
    {
        $this->authorize('updateBranding', Setting::class);

        $color = $resolver->get('branding.brand_color', '#7C4CD5');
        $color = is_string($color) && $color !== '' ? $color : '#7C4CD5';
        $scale = $branding->generate($color);
        $logoId = $resolver->get('branding.logo_file_id');
        $logo = is_numeric($logoId) ? StoredFile::query()->find((int) $logoId) : null;

        return view('settings::app.branding.edit', [
            'color' => $color,
            'scale' => $scale,
            'css' => $branding->css($scale),
            'logo' => $logo,
        ]);
    }

    public function update(Request $request, SaveBranding $action): RedirectResponse
    {
        $this->authorize('updateBranding', Setting::class);

        $data = $request->validate([
            'brand_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $userId = (int) $request->user()?->getAuthIdentifier();
        $organizationId = Tenancy::current()->requireOrganization();
        $logo = $request->file('logo');

        $action->execute(
            color: (string) $data['brand_color'],
            logo: $logo,
            reason: isset($data['reason']) && $data['reason'] !== '' ? (string) $data['reason'] : null,
            userId: $userId,
            organizationId: $organizationId,
        );

        return redirect()
            ->route('app.settings.branding.edit')
            ->with('toast', __('settings::screens.branding.saved'));
    }
}
