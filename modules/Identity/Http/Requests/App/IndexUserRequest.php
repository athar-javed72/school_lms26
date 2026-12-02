<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Core\Enums\Portal;
use Modules\Core\Rules\BranchExists;
use Modules\Core\Rules\TenantExists;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;

final class IndexUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', User::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::enum(UserStatus::class)],
            'role_uuid' => ['nullable', new TenantExists(Role::class)],
            'branch_uuid' => ['nullable', new BranchExists],
            'portal' => ['nullable', Rule::enum(Portal::class)],
        ];
    }
}
