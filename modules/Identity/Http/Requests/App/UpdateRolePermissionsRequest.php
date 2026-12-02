<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Identity\Models\Role;

final class UpdateRolePermissionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Role $role */
        $role = $this->route('role');

        return $this->user()?->can('update', $role) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'permissions' => ['required', 'array'],
            'permissions.*' => ['nullable', Rule::enum(VisibilityLevel::class)],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => __('identity::errors.reason_required'),
            'reason.min' => __('identity::errors.reason_required'),
        ];
    }

    /**
     * @return array<int, VisibilityLevel|null>
     */
    public function permissionMap(): array
    {
        /** @var array<string, string|null> $raw */
        $raw = $this->validated('permissions');
        $map = [];

        foreach ($raw as $permissionId => $visibility) {
            $map[(int) $permissionId] = is_string($visibility) && $visibility !== ''
                ? VisibilityLevel::from($visibility)
                : null;
        }

        return $map;
    }
}
