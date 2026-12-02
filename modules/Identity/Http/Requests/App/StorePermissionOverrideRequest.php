<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Requests\App;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Core\Rules\BranchExists;
use Modules\Core\Rules\TenantExists;
use Modules\Identity\Enums\PermissionOverrideEffect;
use Modules\Identity\Models\Permission;
use Modules\Identity\Models\User;
use Modules\Identity\Policies\UserPermissionOverridePolicy;
use Modules\Organization\Models\Institution;

final class StorePermissionOverrideRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        if (! $actor instanceof User) {
            return false;
        }

        $userUuid = $this->input('user_uuid');
        $target = is_string($userUuid) && $userUuid !== ''
            ? User::query()->where('uuid', $userUuid)->first()
            : null;

        return app(UserPermissionOverridePolicy::class)->create($actor, $target);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $scopeType = $this->input('scope_type');

        return [
            'user_uuid' => ['required', new TenantExists(User::class)],
            'permission_id' => ['required', new TenantExists(Permission::class, 'id')],
            'effect' => ['required', Rule::enum(PermissionOverrideEffect::class)],
            'scope_type' => ['required', Rule::enum(ScopeType::class)],
            'scope_uuid' => array_merge(
                ['nullable', 'string'],
                $scopeType === ScopeType::Branch->value ? [new BranchExists] : (
                    $scopeType === ScopeType::Institution->value ? [new TenantExists(Institution::class)] : []
                ),
            ),
            'visibility' => ['nullable', Rule::enum(VisibilityLevel::class)],
            'reason' => ['required', 'string', 'max:500'],
            'expires_at' => ['nullable', 'date'],
        ];
    }

    public function expiresAt(): ?CarbonImmutable
    {
        $value = $this->validated('expires_at');

        return is_string($value) && $value !== ''
            ? CarbonImmutable::parse($value)
            : null;
    }
}
