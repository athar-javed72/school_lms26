<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Identity\Models\User;

final class DeactivateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User $user */
        $user = $this->route('user');

        return $this->user()?->can('delete', $user) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
