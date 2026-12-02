<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserPermissionOverride;
use Modules\Identity\Policies\UserPermissionOverridePolicy;

final class DestroyPermissionOverrideRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        /** @var UserPermissionOverride $override */
        $override = $this->route('permission_override');

        if (! $actor instanceof User) {
            return false;
        }

        return app(UserPermissionOverridePolicy::class)->delete($actor, $override);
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
