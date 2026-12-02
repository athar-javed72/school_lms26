<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Requests\App;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Identity\Policies\UserRoleAssignmentPolicy;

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
            $targetId = $this->input('user_id');
            $target = is_numeric($targetId) ? User::query()->find((int) $targetId) : null;
        }

        return app(UserRoleAssignmentPolicy::class)->assign($actor, $target);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['required_without:user', Rule::exists(User::class, 'id')],
            'role_id' => ['required', Rule::exists(Role::class, 'id')],
            'scope_type' => ['required', Rule::enum(ScopeType::class)],
            'scope_id' => ['nullable', 'integer', 'min:1'],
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
