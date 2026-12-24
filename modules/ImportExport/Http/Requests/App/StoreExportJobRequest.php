<?php

declare(strict_types=1);

namespace Modules\ImportExport\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Modules\ImportExport\Models\ExportJob;

final class StoreExportJobRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $type = $this->input('export_type');

        return $user !== null
            && is_string($type)
            && $user->can('create', [ExportJob::class, $type]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'export_type' => ['required', 'string', 'max:60'],
            'format' => ['required', 'string', 'in:xlsx,csv'],
            'filters' => ['nullable', 'array'],
            'filters.*' => ['nullable', 'string', 'max:255'],
        ];
    }
}
