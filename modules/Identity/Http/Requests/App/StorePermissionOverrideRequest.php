<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Requests\App;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Identity\Enums\PermissionOverrideEffect;
use Modules\Identity\Models\Permission;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserPermissionOverride;
use Modules\Identity\Policies\UserPermissionOverridePolicy;

final class StorePermissionOverrideRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        if (! $actor instanceof User) {
            return false;
        }

        $targetId = $this->input('user_id');
        $target = is_numeric($targetId) ? User::query()->find((int) $targetId) : null;

        return app(UserPermissionOverridePolicy::class)->create($actor, $target);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['required', Rule::exists(User::class, 'id')],
            'permission_id' => ['required', Rule::exists(Permission::class, 'id')],
            'effect' => ['required', Rule::enum(PermissionOverrideEffect::class)],
            'scope_type' => ['required', Rule::enum(ScopeType::class)],
            'scope_id' => ['nullable', 'integer', 'min:1'],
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