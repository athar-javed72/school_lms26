<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Academic\Models\AcademicClass;

final class UpdateAcademicClassRequest extends FormRequest
{
    public function authorize(): bool
    {
        $academicClass = $this->route('academicClass');

        return $academicClass instanceof AcademicClass && ($this->user()?->can('update', $academicClass) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name', '')),
            'name_ur' => trim((string) $this->input('name_ur', '')),
            'reason' => is_string($this->input('reason')) ? trim($this->input('reason')) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'name_ur' => ['required', 'string', 'max:100'],
            'display_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
