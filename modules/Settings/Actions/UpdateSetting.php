<?php

declare(strict_types=1);

namespace Modules\Settings\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Contracts\SettingValueValidator;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Settings\Data\SettingDefinition;
use Modules\Settings\Enums\SettingScope;
use Modules\Settings\Enums\SettingType;
use Modules\Settings\Events\SettingChanged;
use Modules\Settings\Models\PlatformSetting;
use Modules\Settings\Models\Setting;
use Modules\Settings\Services\SettingResolver;
use Modules\Settings\Support\SettingRegistry;

final class UpdateSetting
{
    public function __construct(
        private readonly SettingRegistry $registry,
        private readonly SettingResolver $resolver,
        private readonly AuditRecorder $audit,
    ) {}

    public function execute(
        string $key,
        SettingScope $scope,
        int $scopeId,
        mixed $value,
        ?string $reason,
        int $userId,
    ): void {
        $definition = $this->registry->get($key);
        $value = $this->normalize($definition, $value);
        if ($definition->validator !== null) {
            /** @var SettingValueValidator $validator */
            $validator = app($definition->validator);
            $value = $validator->validate($value);
        }
        $this->assertScopeAllowed($definition, $scope);
        $this->assertTightening($definition, $scope, $scopeId, $value, $reason);

        $organizationId = Tenancy::current()->requireOrganization();

        DB::transaction(function () use ($definition, $scope, $scopeId, $value, $reason, $userId, $organizationId): void {
            /** @var Setting|null $existing */
            $existing = Setting::query()
                ->where('scope_type', $scope->value)
                ->where('scope_id', $scopeId)
                ->where('setting_key', $definition->key)
                ->lockForUpdate()
                ->first();

            $old = $existing?->value;
            if ($existing !== null && $old === $value) {
                return;
            }

            if ($existing === null) {
                $existing = new Setting([
                    'scope_type' => $scope,
                    'scope_id' => $scopeId,
                    'setting_key' => $definition->key,
                    'created_by' => $userId,
                ]);
            }

            $existing->value = $value;
            $existing->updated_by = $userId;
            $existing->save();

            $this->audit->record(new AuditEntry(
                action: 'settings.setting.updated',
                module: 'settings',
                auditableType: 'setting',
                auditableId: (int) $existing->id,
                auditableUuid: $existing->uuid,
                oldValues: ['key' => $definition->key, 'value' => $old],
                newValues: ['key' => $definition->key, 'scope' => $scope->value, 'value' => $value],
                reason: $reason,
            ));

            $this->resolver->bumpVersion();

            SettingChanged::dispatch($organizationId, $definition->key, $scope->value, $scopeId, $old, $value);
        });
    }

    public function reset(string $key, SettingScope $scope, int $scopeId, ?string $reason, int $userId): void
    {
        $definition = $this->registry->get($key);
        $organizationId = Tenancy::current()->requireOrganization();

        DB::transaction(function () use ($definition, $scope, $scopeId, $reason, $organizationId): void {
            /** @var Setting|null $existing */
            $existing = Setting::query()
                ->where('scope_type', $scope->value)
                ->where('scope_id', $scopeId)
                ->where('setting_key', $definition->key)
                ->lockForUpdate()
                ->first();

            if ($existing === null) {
                return;
            }

            $old = $existing->value;
            $uuid = $existing->uuid;
            $id = (int) $existing->id;
            $existing->delete();

            $this->audit->record(new AuditEntry(
                action: 'settings.setting.reset',
                module: 'settings',
                auditableType: 'setting',
                auditableId: $id,
                auditableUuid: $uuid,
                oldValues: ['key' => $definition->key, 'value' => $old],
                newValues: ['key' => $definition->key, 'value' => null, 'inherited' => true],
                reason: $reason,
            ));

            $this->resolver->bumpVersion();
            SettingChanged::dispatch($organizationId, $definition->key, $scope->value, $scopeId, $old, null);
        });
    }

    private function assertScopeAllowed(SettingDefinition $definition, SettingScope $scope): void
    {
        if (! in_array($scope->value, $definition->scopes, true)) {
            throw new DomainRuleViolation(
                errorCode: 'settings.scope_not_allowed',
                translationKey: 'settings::errors.scope_not_allowed',
            );
        }
    }

    private function assertTightening(
        SettingDefinition $definition,
        SettingScope $scope,
        int $scopeId,
        mixed $value,
        ?string $reason,
    ): void {
        if (! $definition->tightenOnly) {
            return;
        }

        $parent = $this->resolver->parentValue($definition->key, $scope, $scopeId);
        if (! $this->isLooser($definition, $value, $parent)) {
            return;
        }

        $platformLocked = PlatformSetting::query()->where('setting_key', $definition->key)->exists();
        $reasonOk = is_string($reason) && mb_strlen(trim($reason)) >= 10;
        $organizationMayLoosenTwoFactor = $definition->key === 'identity.require_two_factor_for_sensitive'
            && $scope === SettingScope::Organization
            && ! $platformLocked
            && $reasonOk;

        if ($organizationMayLoosenTwoFactor) {
            return;
        }

        if ($definition->key === 'identity.require_two_factor_for_sensitive' && ! $reasonOk && $scope === SettingScope::Organization && ! $platformLocked) {
            throw new DomainRuleViolation(
                errorCode: 'settings.reason_required',
                translationKey: 'settings::errors.reason_required',
            );
        }

        throw new DomainRuleViolation(
            errorCode: 'settings.tighten_only',
            translationKey: 'settings::errors.tighten_only',
        );
    }

    private function isLooser(SettingDefinition $definition, mixed $value, mixed $parent): bool
    {
        if ($definition->tightenDirection === 'min') {
            return (int) $value > (int) $parent;
        }

        return $parent === true && $value === false;
    }

    private function normalize(SettingDefinition $definition, mixed $value): mixed
    {
        return match ($definition->type) {
            SettingType::Bool => filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? (bool) $value,
            SettingType::Int => (int) $value,
            SettingType::Decimal => number_format((float) $value, 2, '.', ''),
            SettingType::Json => $this->decodeJson($value),
            default => is_string($value) ? trim($value) : $value,
        };
    }

    /**
     * @return array<mixed>
     */
    private function decodeJson(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (! is_string($value) || trim($value) === '') {
            throw new DomainRuleViolation(
                errorCode: 'settings.invalid_json',
                translationKey: 'settings::errors.invalid_json',
            );
        }

        $decoded = json_decode($value, true);
        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
            throw new DomainRuleViolation(
                errorCode: 'settings.invalid_json',
                translationKey: 'settings::errors.invalid_json',
            );
        }

        return $decoded;
    }
}
