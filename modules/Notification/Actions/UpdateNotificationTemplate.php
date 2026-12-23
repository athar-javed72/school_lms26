<?php

declare(strict_types=1);

namespace Modules\Notification\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Models\User;
use Modules\Notification\Data\NotificationEventDefinition;
use Modules\Notification\Enums\NotificationChannel;
use Modules\Notification\Models\NotificationTemplate;
use Modules\Notification\Services\TemplateRenderer;
use Modules\Notification\Support\NotificationEventRegistry;

/**
 * SCR-NTF-004: saves the organization's English and Urdu override of a registry template.
 * Text identical to the code default stores no row; reset removes the organization rows so
 * the default applies again (DEC-244). Audited through the Auditable model.
 */
final class UpdateNotificationTemplate
{
    public const LOCALES = ['en', 'ur'];

    /** Placeholders the dispatcher fills for every event. */
    public const GLOBAL_PLACEHOLDERS = ['product', 'organization_name'];

    public function __construct(
        private readonly NotificationEventRegistry $events,
        private readonly TemplateRenderer $renderer,
    ) {}

    /**
     * @param  array<string, array{subject?: string|null, body?: string|null}>  $texts  locale => text
     */
    public function execute(User $actor, string $eventKey, NotificationChannel $channel, array $texts): void
    {
        $definition = $this->definition($eventKey, $channel);
        $allowed = [...array_keys($definition->placeholders), ...self::GLOBAL_PLACEHOLDERS];

        $normalized = [];
        foreach (self::LOCALES as $locale) {
            $default = $definition->template($channel, $locale) ?? ['body' => ''];
            $body = trim((string) ($texts[$locale]['body'] ?? ''));
            $subject = $channel === NotificationChannel::Sms ? null : trim((string) ($texts[$locale]['subject'] ?? ''));

            if ($body === '') {
                throw new DomainRuleViolation(
                    errorCode: 'notification.template_body_required',
                    translationKey: 'notification::errors.template_body_required',
                    context: ['locale' => strtoupper($locale)],
                );
            }

            $used = array_unique([
                ...$this->renderer->placeholdersIn($body),
                ...$this->renderer->placeholdersIn((string) $subject),
            ]);
            $unknown = array_values(array_diff($used, $allowed));
            if ($unknown !== []) {
                throw new DomainRuleViolation(
                    errorCode: 'notification.template_unknown_placeholder',
                    translationKey: 'notification::errors.template_unknown_placeholder',
                    context: ['placeholders' => implode(', ', $unknown)],
                );
            }

            $defaultUsed = $this->renderer->placeholdersIn($default['body']);
            foreach ($definition->sensitivePlaceholders as $sensitive) {
                if (in_array($sensitive, $defaultUsed, true) && ! in_array($sensitive, $used, true)) {
                    throw new DomainRuleViolation(
                        errorCode: 'notification.template_placeholder_required',
                        translationKey: 'notification::errors.template_placeholder_required',
                        context: ['placeholder' => $sensitive],
                    );
                }
            }

            $defaultSubject = trim((string) ($default['subject'] ?? $default['title'] ?? ''));
            $normalized[$locale] = [
                'subject' => $subject === '' ? null : $subject,
                'body' => $body,
                'is_default' => $body === trim($default['body']) && (string) $subject === $defaultSubject,
            ];
        }

        DB::transaction(function () use ($actor, $eventKey, $channel, $normalized): void {
            foreach ($normalized as $locale => $text) {
                /** @var NotificationTemplate|null $row */
                $row = NotificationTemplate::query()
                    ->withTrashed()
                    ->where('event_key', $eventKey)
                    ->where('channel', $channel->value)
                    ->where('locale', $locale)
                    ->where('institution_key', 0)
                    ->lockForUpdate()
                    ->first();

                if ($text['is_default']) {
                    $row?->forceDelete();

                    continue;
                }

                if ($row === null) {
                    NotificationTemplate::query()->create([
                        'event_key' => $eventKey,
                        'channel' => $channel->value,
                        'locale' => $locale,
                        'institution_id' => null,
                        'subject' => $text['subject'],
                        'body' => $text['body'],
                        'is_active' => true,
                        'created_by' => $actor->id,
                        'updated_by' => $actor->id,
                    ]);

                    continue;
                }

                if ($row->trashed()) {
                    $row->restore();
                }

                $row->fill([
                    'subject' => $text['subject'],
                    'body' => $text['body'],
                    'is_active' => true,
                    'updated_by' => $actor->id,
                ])->save();
            }
        });
    }

    /**
     * Removes the organization's English and Urdu rows so the registry default applies again.
     */
    public function reset(string $eventKey, NotificationChannel $channel): int
    {
        $this->definition($eventKey, $channel);

        return DB::transaction(function () use ($eventKey, $channel): int {
            $rows = NotificationTemplate::query()
                ->withTrashed()
                ->where('event_key', $eventKey)
                ->where('channel', $channel->value)
                ->where('institution_key', 0)
                ->lockForUpdate()
                ->get();

            foreach ($rows as $row) {
                $row->forceDelete();
            }

            return $rows->count();
        });
    }

    private function definition(string $eventKey, NotificationChannel $channel): NotificationEventDefinition
    {
        $definition = $this->events->find($eventKey);

        if ($definition === null || ! $channel->isSupported() || $definition->template($channel, 'en') === null) {
            throw new DomainRuleViolation(
                errorCode: 'notification.template_not_found',
                translationKey: 'notification::errors.template_not_found',
            );
        }

        return $definition;
    }
}
