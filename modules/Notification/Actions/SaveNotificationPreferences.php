<?php

declare(strict_types=1);

namespace Modules\Notification\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Identity\Models\User;
use Modules\Notification\Data\NotificationEventDefinition;
use Modules\Notification\Models\NotificationPreference;
use Modules\Notification\Services\RuleCatalog;

/**
 * SCR-NTF-002: per-user opt-outs per event and channel. Critical events cannot be muted (DEC-244).
 * Organization users get notification_preferences rows (only opt-outs are stored, absence means on);
 * platform accounts have no organization and keep the same matrix in their user preferences bag.
 */
final class SaveNotificationPreferences
{
    public const PLATFORM_BAG_KEY = 'notification_opt_outs';

    public function __construct(
        private readonly RuleCatalog $catalog,
    ) {}

    /**
     * Events and channels the user may mute: non-critical, enabled events on their effective channels.
     *
     * @return array<string, array{definition: NotificationEventDefinition, channels: list<string>}>
     */
    public function mutable(): array
    {
        $rows = $this->catalog->rows();
        $mutable = [];

        foreach ($this->catalog->definitions() as $key => $definition) {
            $rule = $this->catalog->effective($definition, $rows[$key] ?? null);

            // Events without default recipients (broadcasts) pick their channels per send.
            $channels = $definition->recipientResolverKeys === []
                ? $this->catalog->templatedChannels($definition)
                : $rule['channels'];

            if ($rule['critical'] || ! $rule['enabled'] || $channels === []) {
                continue;
            }

            $mutable[$key] = ['definition' => $definition, 'channels' => $channels];
        }

        return $mutable;
    }

    /**
     * All enabled events grouped by module for SCR-NTF-002: critical events appear locked on,
     * while non-critical events can be toggled per channel.
     *
     * @return array<string, array<string, array{definition: NotificationEventDefinition, channels: list<string>, critical: bool}>>
     */
    public function grouped(): array
    {
        $rows = $this->catalog->rows();
        $groups = [];

        foreach ($this->catalog->definitions() as $key => $definition) {
            $rule = $this->catalog->effective($definition, $rows[$key] ?? null);

            // Events without default recipients (broadcasts) pick their channels per send.
            $channels = $definition->recipientResolverKeys === []
                ? $this->catalog->templatedChannels($definition)
                : $rule['channels'];

            if (! $rule['enabled'] || $channels === []) {
                continue;
            }

            $groups[$definition->module][$key] = [
                'definition' => $definition,
                'channels' => $channels,
                'critical' => $rule['critical'],
            ];
        }

        return $groups;
    }

    /**
     * @return array<string, list<string>> event key => muted channels
     */
    public function optOuts(User $user): array
    {
        if ($user->isPlatformUser()) {
            $bag = $user->preferenceBag()[self::PLATFORM_BAG_KEY] ?? [];

            return is_array($bag) ? $this->normalizeMatrix($bag) : [];
        }

        $optOuts = [];
        NotificationPreference::query()
            ->where('user_id', $user->id)
            ->where('is_enabled', false)
            ->get()
            ->each(static function (NotificationPreference $preference) use (&$optOuts): void {
                $optOuts[$preference->event_key][] = $preference->channel->value;
            });

        return $optOuts;
    }

    /**
     * @param  array<string, array<string, mixed>>  $enabled  event key => channel => checked
     */
    public function execute(User $user, array $enabled): void
    {
        $muted = [];
        foreach ($this->mutable() as $key => $entry) {
            foreach ($entry['channels'] as $channel) {
                if (! filter_var($enabled[$key][$channel] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    $muted[$key][] = $channel;
                }
            }
        }

        if ($user->isPlatformUser()) {
            DB::transaction(static function () use ($user, $muted): void {
                $preferences = $user->preferenceBag();
                $preferences[self::PLATFORM_BAG_KEY] = $muted;
                $user->preferences = $preferences;
                $user->save();
            });

            return;
        }

        $mutable = $this->mutable();

        DB::transaction(static function () use ($user, $muted, $mutable): void {
            foreach ($mutable as $key => $entry) {
                foreach ($entry['channels'] as $channel) {
                    $isMuted = in_array($channel, $muted[$key] ?? [], true);

                    if (! $isMuted) {
                        NotificationPreference::query()
                            ->where('user_id', $user->id)
                            ->where('event_key', $key)
                            ->where('channel', $channel)
                            ->delete();

                        continue;
                    }

                    NotificationPreference::query()->updateOrCreate(
                        ['user_id' => $user->id, 'event_key' => $key, 'channel' => $channel],
                        ['is_enabled' => false, 'created_by' => $user->id, 'updated_by' => $user->id],
                    );
                }
            }
        });
    }

    /**
     * @param  array<mixed>  $matrix
     * @return array<string, list<string>>
     */
    private function normalizeMatrix(array $matrix): array
    {
        $normalized = [];
        foreach ($matrix as $key => $channels) {
            if (is_string($key) && is_array($channels)) {
                $normalized[$key] = array_values(array_filter($channels, 'is_string'));
            }
        }

        return $normalized;
    }
}
