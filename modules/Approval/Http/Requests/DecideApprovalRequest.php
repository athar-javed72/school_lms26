<?php

declare(strict_types=1);

namespace Modules\Approval\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Approval\Enums\ApprovalActionType;

final class DecideApprovalRequest extends FormRequest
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
            'decision' => ['required', 'string', Rule::in([
                ApprovalActionType::Approved->value,
                ApprovalActionType::Rejected->value,
                ApprovalActionType::Returned->value,
            ])],
            'comment' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
