<?php

declare(strict_types=1);

namespace Modules\Notification\Http\Controllers\App;

use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Models\User;
use Modules\Notification\Actions\UpdateNotificationTemplate;
use Modules\Notification\Data\NotificationEventDefinition;
use Modules\Notification\Enums\NotificationChannel;
use Modules\Notification\Http\Requests\UpdateNotificationTemplateRequest;
use Modules\Notification\Models\NotificationTemplate;
use Modules\Notification\Services\RuleCatalog;
use Modules\Notification\Support\NotificationEventRegistry;

/**
 * SCR-NTF-003 / SCR-NTF-004: registry templates per event and channel with the organization's
 * English and Urdu overrides (DEC-244).
 */
final class TemplateController extends Controller
{
    public function index(RuleCatalog $catalog): View
    {
        $this->authorize('viewAny', NotificationTemplate::class);

        /** @var array<string, list<string>> $customized event key => channels with an override */
        $customized = [];
        NotificationTemplate::query()
            ->where('institution_key', 0)
            ->get(['event_key', 'channel'])
            ->each(static function (NotificationTemplate $template) use (&$customized): void {
                $customized[$template->event_key][] = $template->channel->value;
            });

        $groups = [];
        foreach ($catalog->definitions() as $key => $definition) {
            $groups[$definition->module][$key] = [
                'definition' => $definition,
                'channels' => $catalog->templatedChannels($definition),
            ];
        }

        return view('notification::app.templates.index', [
            'groups' => $groups,
            'customized' => $customized,
        ]);
    }

    public function edit(string $event, string $channel, NotificationEventRegistry $events): View
    {
        $this->authorize('update', NotificationTemplate::class);

        [$definition, $channelEnum] = $this->resolve($events, $event, $channel);

        $overrides = NotificationTemplate::query()
            ->where('event_key', $definition->eventKey)
            ->where('channel', $channelEnum->value)
            ->where('institution_key', 0)
            ->get()
            ->keyBy('locale');

        $texts = [];
        foreach (UpdateNotificationTemplate::LOCALES as $locale) {
            $default = $definition->template($channelEnum, $locale) ?? ['body' => ''];
            /** @var NotificationTemplate|null $override */
            $override = $overrides->get($locale);
            $texts[$locale] = [
                'subject' => $override !== null ? $override->subject : ($default['subject'] ?? $default['title'] ?? null),
                'body' => $override !== null ? $override->body : $default['body'],
                'default_subject' => $default['subject'] ?? $default['title'] ?? null,
                'default_body' => $default['body'],
                'customized' => $override !== null,
            ];
        }

        $samples = $definition->placeholders;
        $samples['product'] = (string) config('darsora.product_name', 'Darsora');
        $samples['organization_name'] ??= __('notification::screens.templates.sample_organization');

        return view('notification::app.templates.edit', [
            'definition' => $definition,
            'channel' => $channelEnum,
            'texts' => $texts,
            'samples' => $samples,
            'placeholders' => [...array_keys($definition->placeholders), ...UpdateNotificationTemplate::GLOBAL_PLACEHOLDERS],
            'hasSubject' => $channelEnum !== NotificationChannel::Sms,
        ]);
    }

    public function update(
        UpdateNotificationTemplateRequest $request,
        string $event,
        string $channel,
        NotificationEventRegistry $events,
        UpdateNotificationTemplate $action,
    ): RedirectResponse {
        [$definition, $channelEnum] = $this->resolve($events, $event, $channel);

        /** @var User $actor */
        $actor = $request->user();

        try {
            $action->execute($actor, $definition->eventKey, $channelEnum, $request->texts());
        } catch (DomainRuleViolation $e) {
            return back()->withInput()->with('toast', $e->translatedMessage());
        }

        return redirect()
            ->route('app.notification.templates.edit', ['event' => $definition->eventKey, 'channel' => $channelEnum->value])
            ->with('toast', __('notification::screens.templates.saved'));
    }

    public function reset(string $event, string $channel, NotificationEventRegistry $events, UpdateNotificationTemplate $action): RedirectResponse
    {
        $this->authorize('delete', NotificationTemplate::class);

        [$definition, $channelEnum] = $this->resolve($events, $event, $channel);

        try {
            $action->reset($definition->eventKey, $channelEnum);
        } catch (DomainRuleViolation $e) {
            return back()->with('toast', $e->translatedMessage());
        }

        return redirect()
            ->route('app.notification.templates.edit', ['event' => $definition->eventKey, 'channel' => $channelEnum->value])
            ->with('toast', __('notification::screens.templates.reset_done'));
    }

    /**
     * @return array{0: NotificationEventDefinition, 1: NotificationChannel}
     */
    private function resolve(NotificationEventRegistry $events, string $event, string $channel): array
    {
        $definition = $events->find($event);
        $channelEnum = NotificationChannel::tryFrom($channel);

        abort_if(
            $definition === null || $channelEnum === null || ! $channelEnum->isSupported() || $definition->template($channelEnum, 'en') === null,
            404,
        );

        return [$definition, $channelEnum];
    }
}
