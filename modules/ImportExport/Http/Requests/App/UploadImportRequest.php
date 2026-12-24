<?php

declare(strict_types=1);

namespace Modules\ImportExport\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Modules\ImportExport\Models\ImportJob;

final class UploadImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $type = $this->input('import_type');

        return $user !== null
            && is_string($type)
            && $user->can('create', [ImportJob::class, $type]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxKb = (int) ceil(((int) config('uploads.max_bytes.import', 20 * 1024 * 1024)) / 1024);

        return [
            'import_type' => ['required', 'string', 'max:60'],
            'file' => ['required', 'file', 'extensions:xlsx,csv', "max:{$maxKb}"],
        ];
    }
}
