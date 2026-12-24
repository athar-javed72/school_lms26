<?php

declare(strict_types=1);

namespace Modules\ImportExport\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Modules\ImportExport\Models\ImportMapping;

final class UpdateImportMappingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $mapping = $this->route('mapping');

        return $user !== null
            && $mapping instanceof ImportMapping
            && $user->can('update', $mapping);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $name = $this->input('name');
        if (is_string($name)) {
            $this->merge(['name' => trim($name)]);
        }
    }
}
