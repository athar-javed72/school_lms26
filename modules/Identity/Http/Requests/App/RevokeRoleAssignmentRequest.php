<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserRoleAssignment;
use Modules\Identity\Policies\UserRoleAssignmentPolicy;

final class RevokeRoleAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        /** @var UserRoleAssignment $assignment */
        $assignment = $this->route('role_assignment');

        if (! $actor instanceof User) {
            return false;
        }

        return app(UserRoleAssignmentPolicy::class)->revoke($actor, $assignment);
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
