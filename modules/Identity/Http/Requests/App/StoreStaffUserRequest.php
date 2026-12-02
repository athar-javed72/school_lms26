<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Identity\Models\User;
use Modules\Organization\Models\Branch;

final class StoreStaffUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', User::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $mobile = $this->input('mobile');
        if (is_string($mobile)) {
            $this->merge(['mobile' => preg_replace('/\s+/', '', $mobile) ?: null]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'name_ur' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'mobile' => ['nullable', 'string', 'max:32'],
            'username' => ['nullable', 'string', 'max:64'],
            'locale' => ['required', Rule::in(['en', 'ur'])],
            'preferred_branch_id' => ['nullable', Rule::exists(Branch::class, 'id')],
            'send_invite' => ['sometimes', 'boolean'],
        ];
    }
}
