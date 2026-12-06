<?php

declare(strict_types=1);

namespace Modules\Approval\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Core\Rules\BranchExists;
use Modules\Organization\Models\Branch;

final class SaveWorkflowRequest extends FormRequest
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
            'name' => ['nullable', 'string', 'max:150'],
            'branch_id' => ['nullable', 'integer', new BranchExists(Branch::class, 'id')],
            'steps' => ['required', 'array', 'min:1'],
            'steps.*.name' => ['required', 'string', 'max:150'],
            'steps.*.resolver_type' => ['required', 'string', 'max:60'],
            'steps.*.resolver_config' => ['nullable', 'array'],
            'steps.*.mode' => ['nullable', 'string', 'in:any,all'],
            'steps.*.condition' => ['nullable', 'array'],
            'steps.*.condition.field' => ['nullable', 'string'],
            'steps.*.condition.op' => ['nullable', 'string'],
            'steps.*.condition.value' => ['nullable'],
        ];
    }
}
