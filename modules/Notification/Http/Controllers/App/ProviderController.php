<?php

declare(strict_types=1);

namespace Modules\Notification\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Models\User;
use Modules\Notification\Actions\SaveNotificationProvider;
use Modules\Notification\Actions\TestNotificationProvider;
use Modules\Notification\Enums\NotificationChannel;
use Modules\Notification\Http\Requests\SaveNotificationProviderRequest;
use Modules\Notification\Models\NotificationProvider;
use Modules\Notification\Services\ProviderCredentials;

/**
 * SCR-NTF-006: organization SMS providers. Credentials are write-only; screens only show which
 * keys are configured and the delivery report webhook URL.
 */
final class ProviderController extends Controller
{
    public function index(Request $request, ProviderCredentials $credentials): View
    {
        $this->authorize('viewAny', NotificationProvider::class);

        $providers = NotificationProvider::query()
            ->where('channel', NotificationChannel::Sms->value)
            ->orderByDesc('is_primary')
            ->orderByDesc('is_fallback')
            ->orderBy('name')
            ->get();

        /** @var array<int, list<string>> $configured */
        $configured = [];
        foreach ($providers as $provider) {
            $configured[(int) $provider->id] = $credentials->configuredKeys($provider->credentials);
        }

        return view('notification::app.providers.index', [
            'providers' => $providers,
            'configured' => $configured,
            'webhookUrl' => $this->webhookUrl(),
            'actorMobile' => $request->user() instanceof User ? $request->user()->mobile_e164 : null,
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', NotificationProvider::class);

        return view('notification::app.providers.create', [
            'drivers' => SaveNotificationProvider::drivers(),
            'webhookUrl' => $this->webhookUrl(),
        ]);
    }

    public function store(SaveNotificationProviderRequest $request, SaveNotificationProvider $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $action->execute($actor, null, $request->providerAttributes(), $request->credentials(), $request->webhookToken());
        } catch (DomainRuleViolation $e) {
            return back()
                ->withInput($request->except(['credentials', 'webhook_token']))
                ->withErrors(['credentials' => $e->translatedMessage()])
                ->with('toast', $e->translatedMessage());
        }

        return redirect()
            ->route('app.notification.providers.index')
            ->with('toast', __('notification::screens.providers.saved'));
    }

    public function edit(string $provider, ProviderCredentials $credentials): View
    {
        $record = $this->find($provider);
        $this->authorize('update', $record);

        $values = $record->credentials;

        return view('notification::app.providers.edit', [
            'provider' => $record,
            'drivers' => SaveNotificationProvider::drivers(),
            'configuredKeys' => $credentials->configuredKeys($values),
            'hasWebhookToken' => $credentials->webhookTokens($values) !== [],
            'webhookUrl' => $this->webhookUrl(),
        ]);
    }

    public function update(SaveNotificationProviderRequest $request, string $provider, SaveNotificationProvider $action): RedirectResponse
    {
        $record = $request->provider();
        abort_if($record === null, 404);

        /** @var User $actor */
        $actor = $request->user();

        try {
            $action->execute($actor, $record, $request->providerAttributes(), $request->credentials(), $request->webhookToken());
        } catch (DomainRuleViolation $e) {
            return back()
                ->withInput($request->except(['credentials', 'webhook_token']))
                ->withErrors(['credentials' => $e->translatedMessage()])
                ->with('toast', $e->translatedMessage());
        }

        return redirect()
            ->route('app.notification.providers.index')
            ->with('toast', __('notification::screens.providers.saved'));
    }

    public function destroy(string $provider, SaveNotificationProvider $action): RedirectResponse
    {
        $record = $this->find($provider);
        $this->authorize('delete', $record);

        $action->delete($record);

        return redirect()
            ->route('app.notification.providers.index')
            ->with('toast', __('notification::screens.providers.deleted'));
    }

    public function test(Request $request, string $provider, TestNotificationProvider $action): RedirectResponse
    {
        $record = $this->find($provider);
        $this->authorize('test', $record);

        /** @var User $actor */
        $actor = $request->user();

        try {
            $result = $action->execute($actor, $record);
        } catch (DomainRuleViolation $e) {
            return back()->with('toast', $e->translatedMessage());
        }

        return redirect()
            ->route('app.notification.providers.index')
            ->with('toast', $result->success
                ? __('notification::screens.providers.test_sent')
                : __('notification::screens.providers.test_failed', ['error' => (string) $result->error]));
    }

    private function find(string $uuid): NotificationProvider
    {
        /** @var NotificationProvider $record */
        $record = NotificationProvider::query()
            ->where('uuid', $uuid)
            ->where('channel', NotificationChannel::Sms->value)
            ->firstOrFail();

        return $record;
    }

    private function webhookUrl(): string
    {
        return route('webhooks.notification.sms_dlr', ['organization_uuid' => (string) Tenancy::current()->organizationUuid]);
    }
}
