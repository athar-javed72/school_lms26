<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Academic\Enums\SubjectRequirement;
use Modules\Academic\Enums\TargetQualification;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\Subject;
use Modules\Core\Rules\TenantExists;

final class StoreClassSubjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        $academicClass = $this->route('academicClass');

        return $academicClass instanceof AcademicClass && ($this->user()?->can('create', [ClassSubject::class, $academicClass]) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'alternative_set' => is_string($this->input('alternative_set')) && trim($this->input('alternative_set')) !== '' ? trim($this->input('alternative_set')) : null,
            'elective_bucket' => is_string($this->input('elective_bucket')) && trim($this->input('elective_bucket')) !== '' ? trim($this->input('elective_bucket')) : null,
            'qualification' => is_string($this->input('qualification')) && trim($this->input('qualification')) !== '' ? trim($this->input('qualification')) : null,
            'components_input' => is_string($this->input('components_input')) && trim($this->input('components_input')) !== '' ? trim($this->input('components_input')) : null,
            'reason' => is_string($this->input('reason')) ? trim($this->input('reason')) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'subject_uuid' => ['required', 'string', new TenantExists(Subject::class)],
            'requirement' => ['required', 'string', Rule::enum(SubjectRequirement::class)],
            'alternative_set' => ['nullable', 'string', 'max:40'],
            'elective_bucket' => ['nullable', 'string', 'max:40'],
            'periods_per_week' => ['required', 'integer', 'min:1', 'max:60'],
            'components_input' => ['nullable', 'string', 'max:500'],
            'qualification' => ['nullable', 'string', Rule::enum(TargetQualification::class)],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
