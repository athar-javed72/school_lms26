<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Identity\Rules\PasswordPolicy;

final class OtpVerifyRequest extends FormRequest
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
        return [
            'destination' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'size:6'],
            'password' => ['required', 'string', 'confirmed', new PasswordPolicy],
            'password_confirmation' => ['required', 'string'],
        ];
    }
}
