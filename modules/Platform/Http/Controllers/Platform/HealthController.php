<?php

declare(strict_types=1);

namespace Modules\Platform\Http\Controllers\Platform;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Modules\Platform\Http\Controllers\Controller;
use Modules\Platform\Services\SystemHealthReader;
use Modules\Settings\Models\PlatformSetting;

final class HealthController extends Controller
{
    /** Platform setting written by the notification engine for the SMS fallback provider (DEC-243). */
    private const PLATFORM_SMS_SETTING = 'notification.platform_sms_provider';

    public function show(SystemHealthReader $health): View
    {
        Gate::authorize('platform.organization.view');

        return view('platform::platform.health.show', [
            ...$health->snapshot(),
            'platformSms' => $this->platformSmsSummary(),
            'canManagePlatformSms' => Gate::allows('platform.organization.manage'),
        ]);
    }

    public function retry(string $uuid): RedirectResponse
    {
        Gate::authorize('platform.organization.manage');

        Artisan::call('queue:retry', ['id' => [$uuid]]);

        return back()->with('toast', __('platform::screens.health.retried'));
    }

    public function discard(string $uuid): RedirectResponse
    {
        Gate::authorize('platform.organization.manage');

        Artisan::call('queue:forget', ['id' => $uuid]);

        return back()->with('toast', __('platform::screens.health.discarded'));
    }

    /**
     * Non-secret summary only; credentials stay encrypted and are never decoded here.
     *
     * @return array{configured: bool, driver: string|null, sender_id: string|null, is_active: bool, rate_limit_per_minute: int|null, updated_at: string|null}
     */
    private function platformSmsSummary(): array
    {
        $value = PlatformSetting::query()->where('setting_key', self::PLATFORM_SMS_SETTING)->value('value');
        $config = is_array($value) ? $value : [];

        return [
            'configured' => $config !== [],
            'driver' => is_string($config['driver'] ?? null) ? $config['driver'] : null,
            'sender_id' => is_string($config['sender_id'] ?? null) ? $config['sender_id'] : null,
            'is_active' => $config !== [] && ($config['is_active'] ?? true) !== false,
            'rate_limit_per_minute' => is_numeric($config['rate_limit_per_minute'] ?? null) ? (int) $config['rate_limit_per_minute'] : null,
            'updated_at' => is_string($config['updated_at'] ?? null) ? $config['updated_at'] : null,
        ];
    }
}
