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
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Identity\Policies\UserRoleAssignmentPolicy;
use Modules\Organization\Models\Institution;

final class StoreRoleAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        if (! $actor instanceof User) {
            return false;
        }

        $routeUser = $this->route('user');
        if ($routeUser instanceof User) {
            $target = $routeUser;
        } else {
            $userUuid = $this->input('user_uuid');
            $target = is_string($userUuid) && $userUuid !== ''
                ? User::query()->where('uuid', $userUuid)->first()
                : null;
        }

        return app(UserRoleAssignmentPolicy::class)->assign($actor, $target);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $scopeType = $this->input('scope_type');

        return [
            'user_uuid' => ['required_without:user', new TenantExists(User::class)],
            'role_uuid' => ['required', new TenantExists(Role::class)],
            'scope_type' => ['required', Rule::enum(ScopeType::class)],
            'scope_uuid' => array_merge(
                ['nullable', 'string'],
                $scopeType === ScopeType::Branch->value ? [new BranchExists] : (
                    $scopeType === ScopeType::Institution->value ? [new TenantExists(Institution::class)] : []
                ),
            ),
            'visibility' => ['nullable', Rule::enum(VisibilityLevel::class)],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function startsOn(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->validated('starts_on'))->startOfDay();
    }

    public function endsOn(): ?CarbonImmutable
    {
        $value = $this->validated('ends_on');

        return is_string($value) && $value !== ''
            ? CarbonImmutable::parse($value)->startOfDay()
            : null;
    }
}
