<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Academic\Enums\SubjectRequirement;
use Modules\Academic\Enums\TargetQualification;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Models\Subject;
use Modules\Core\Rules\TenantExists;

final class SaveStudyGroupSubjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        $group = $this->route('group');

        return $group instanceof StudyGroup && ($this->user()?->can('update', $group) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'alternative_set' => is_string($this->input('alternative_set')) ? trim($this->input('alternative_set')) : null,
            'elective_bucket' => is_string($this->input('elective_bucket')) ? trim($this->input('elective_bucket')) : null,
            'components_input' => is_string($this->input('components_input')) ? trim($this->input('components_input')) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'education_level_uuid' => ['required', 'string', new TenantExists(EducationLevel::class)],
            'subject_uuid' => ['required', 'string', new TenantExists(Subject::class)],
            'requirement' => ['required', 'string', Rule::enum(SubjectRequirement::class)],
            'alternative_set' => ['nullable', 'string', 'max:40'],
            'elective_bucket' => ['nullable', 'string', 'max:40'],
            'default_periods_per_week' => ['required', 'integer', 'min:1', 'max:40'],
            'components_input' => ['nullable', 'string', 'max:1000'],
            'default_qualification' => ['nullable', 'string', Rule::enum(TargetQualification::class)],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ];
    }
}
