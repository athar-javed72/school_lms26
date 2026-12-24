<?php

declare(strict_types=1);

namespace Modules\ImportExport\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Core\Rules\TenantExists;
use Modules\ImportExport\Models\ImportJob;
use Modules\ImportExport\Models\ImportMapping;

final class MapImportColumnsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $job = $this->route('import_job');

        return $user !== null
            && $job instanceof ImportJob
            && $user->can('manage', $job);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'mapping' => ['required', 'array'],
            'mapping.*' => ['nullable', 'string', 'max:60'],
            'date_format' => ['required', 'string', 'in:Y-m-d,d-m-Y,d/m/Y,m/d/Y,d M Y'],
            'duplicate_mode' => ['nullable', 'string', 'in:skip,update'],
            'update_existing' => ['nullable', 'boolean'],
            'import_mapping_uuid' => ['nullable', 'string', 'size:26', new TenantExists(ImportMapping::class, 'uuid')],
            'save_mapping_name' => ['nullable', 'string', 'max:100'],
        ];
    }
}
