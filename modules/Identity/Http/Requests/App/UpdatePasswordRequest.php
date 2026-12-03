<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Validator;
use Modules\Identity\Models\User;
use Modules\Identity\Rules\PasswordPolicy;

final class UpdatePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $user = auth()->user();
        $policy = $user instanceof User ? PasswordPolicy::forUser($user) : new PasswordPolicy;

        return [
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed', $policy],
            'password_confirmation' => ['required', 'string'],
            'logout_other_sessions' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $user = auth()->user();
            if (! $user instanceof User) {
                return;
            }

            $current = (string) $this->input('current_password', '');
            if ($current !== '' && ! Hash::check($current, $user->password)) {
                $validator->errors()->add('current_password', __('identity::auth.password.current_invalid'));
            }
        });
    }
}
