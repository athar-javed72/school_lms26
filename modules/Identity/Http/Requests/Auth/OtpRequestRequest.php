<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

final class OtpRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'destination' => ['required', 'string', 'max:255'],
        ];
    }
}
