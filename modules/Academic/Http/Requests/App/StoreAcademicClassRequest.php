<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\StudyGroup;
use Modules\Core\Rules\TenantExists;

final class StoreAcademicClassRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', AcademicClass::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => is_string($this->input('name')) ? trim($this->input('name')) : null,
            'name_ur' => is_string($this->input('name_ur')) ? trim($this->input('name_ur')) : null,
            'reason' => is_string($this->input('reason')) ? trim($this->input('reason')) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'academic_session_uuid' => ['required', 'string', new TenantExists(AcademicSession::class)],
            'education_level_uuid' => ['required', 'string', new TenantExists(EducationLevel::class)],
            'study_group_uuid' => ['required', 'string', new TenantExists(StudyGroup::class)],
            'name' => ['nullable', 'string', 'max:100'],
            'name_ur' => ['nullable', 'string', 'max:100'],
            'display_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
