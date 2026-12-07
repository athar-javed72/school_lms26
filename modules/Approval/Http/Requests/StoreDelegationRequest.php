<?php

declare(strict_types=1);

namespace Modules\Approval\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Core\Rules\TenantExists;
use Modules\Identity\Models\User;

final class StoreDelegationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'delegator_user_id' => ['nullable', 'integer', new TenantExists(User::class, 'id')],
            'delegate_user_id' => ['required', 'integer', new TenantExists(User::class, 'id')],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'request_types' => ['nullable', 'array'],
            'request_types.*' => ['string'],
        ];
    }
}
