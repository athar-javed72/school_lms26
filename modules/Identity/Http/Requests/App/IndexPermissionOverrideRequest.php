<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Core\Rules\TenantExists;
use Modules\Identity\Models\User;
use Modules\Identity\Policies\UserPermissionOverridePolicy;

final class IndexPermissionOverrideRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        if (! $actor instanceof User) {
            return false;
        }

        return app(UserPermissionOverridePolicy::class)->viewAny($actor);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_uuid' => ['nullable', new TenantExists(User::class)],
        ];
    }
}
