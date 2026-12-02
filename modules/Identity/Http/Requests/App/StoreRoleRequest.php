<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Core\Enums\Portal;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Core\Rules\TenantExists;
use Modules\Identity\Models\Role;

final class StoreRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Role::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'name_ur' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'template_role_uuid' => ['nullable', new TenantExists(Role::class)],
            'portal' => ['required', Rule::enum(Portal::class)],
            'default_visibility' => ['required', Rule::enum(VisibilityLevel::class)],
        ];
    }
}
