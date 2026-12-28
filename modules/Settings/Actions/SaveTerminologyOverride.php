<?php

declare(strict_types=1);

namespace Modules\Settings\Actions;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Tenancy\Tenancy;
use Modules\Settings\Models\TranslationOverride;

final class SaveTerminologyOverride
{
    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    public function execute(string $locale, string $key, string $value, ?int $userId, ?string $reason = null): void
    {
        $organizationId = Tenancy::current()->requireOrganization();

        DB::transaction(function () use ($locale, $key, $value, $userId, $reason, $organizationId): void {
            /** @var TranslationOverride|null $existing */
            $existing = TranslationOverride::query()
                ->where('locale', $locale)
                ->where('translation_key', $key)
                ->lockForUpdate()
                ->first();

            $old = $existing?->value;

            if ($existing === null) {
                $existing = new TranslationOverride([
                    'locale' => $locale,
                    'translation_key' => $key,
                    'created_by' => $userId,
                ]);
            }

            $existing->value = $value;
            $existing->updated_by = $userId;
            $existing->save();

            $this->audit->record(new AuditEntry(
                action: 'settings.terminology.updated',
                module: 'settings',
                auditableType: 'translation_override',
                auditableId: (int) $existing->id,
                auditableUuid: $existing->uuid,
                oldValues: ['key' => $key, 'locale' => $locale, 'value' => $old],
                newValues: ['key' => $key, 'locale' => $locale, 'value' => $value],
                reason: $reason,
            ));

            $this->bump($organizationId);
        });
    }

    public function reset(string $locale, string $key, int $userId): void
    {
        $organizationId = Tenancy::current()->requireOrganization();

        DB::transaction(function () use ($locale, $key, $userId, $organizationId): void {
            /** @var TranslationOverride|null $existing */
            $existing = TranslationOverride::query()
                ->where('locale', $locale)
                ->where('translation_key', $key)
                ->lockForUpdate()
                ->first();

            if ($existing === null) {
                return;
            }

            $old = $existing->value;
            $id = (int) $existing->id;
            $uuid = $existing->uuid;
            $existing->delete();

            $this->audit->record(new AuditEntry(
                action: 'settings.terminology.reset',
                module: 'settings',
                auditableType: 'translation_override',
                auditableId: $id,
                auditableUuid: $uuid,
                oldValues: ['key' => $key, 'locale' => $locale, 'value' => $old],
                newValues: ['key' => $key, 'locale' => $locale, 'value' => null],
                reason: null,
                metadata: ['user_id' => $userId],
            ));

            $this->bump($organizationId);
        });
    }

    private function bump(int $organizationId): void
    {
        $versionKey = "org:{$organizationId}:i18n:version";
        $next = ((int) Cache::get($versionKey, 1)) + 1;
        Cache::forever($versionKey, $next);
    }
}
