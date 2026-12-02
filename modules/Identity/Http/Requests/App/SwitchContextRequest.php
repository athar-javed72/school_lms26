<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;

final class SwitchContextRequest extends FormRequest
{
    /**
     * Baseline ability (DEC-57): any authenticated app portal user may switch branch context.
     */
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
            'active_branch_id' => ['nullable', 'integer', 'min:1'],
            'all_branches' => ['sometimes', 'boolean'],
        ];
    }
}
