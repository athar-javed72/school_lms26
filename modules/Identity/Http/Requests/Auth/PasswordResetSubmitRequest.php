<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Identity\Models\User;
use Modules\Identity\Rules\PasswordPolicy;
use Modules\Identity\Services\OrganizationPasswordBroker;

final class PasswordResetSubmitRequest extends FormRequest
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
        $user = $this->userFromToken();

        return [
            'token' => ['required', 'string'],
            'password' => [
                'required',
                'string',
                'confirmed',
                $user instanceof User ? PasswordPolicy::forUser($user) : new PasswordPolicy,
            ],
            'password_confirmation' => ['required', 'string'],
        ];
    }

    private function userFromToken(): ?User
    {
        $token = $this->input('token');
        if (! is_string($token) || $token === '') {
            return null;
        }

        return app(OrganizationPasswordBroker::class)->validate($token);
    }
}
