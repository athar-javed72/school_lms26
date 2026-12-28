<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\StudyGroup;
use Modules\Core\Rules\TenantExists;

final class SaveElectiveBucketRequest extends FormRequest
{
    public function authorize(): bool
    {
        $group = $this->route('group');

        return $group instanceof StudyGroup && ($this->user()?->can('update', $group) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'bucket_code' => trim((string) $this->input('bucket_code', '')),
            'label' => trim((string) $this->input('label', '')),
            'label_ur' => is_string($this->input('label_ur')) ? trim($this->input('label_ur')) : null,
            'timetable_block_label' => is_string($this->input('timetable_block_label')) ? trim($this->input('timetable_block_label')) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'education_level_uuid' => ['required', 'string', new TenantExists(EducationLevel::class)],
            'bucket_code' => ['required', 'string', 'max:40'],
            'label' => ['required', 'string', 'max:100'],
            'label_ur' => ['nullable', 'string', 'max:100'],
            'min_choices' => ['required', 'integer', 'min:0', 'max:20'],
            'max_choices' => ['required', 'integer', 'min:0', 'max:20', 'gte:min_choices'],
            'timetable_block_label' => ['nullable', 'string', 'max:20'],
        ];
    }
}
