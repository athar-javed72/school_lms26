<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Enums\EducationStage;
use Modules\Academic\Models\EducationLevel;
use Modules\Core\Rules\TenantExists;
use Modules\Organization\Models\Institution;

final class SaveEducationLevelRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        $level = $this->route('level');
        if ($level instanceof EducationLevel) {
            return $user->can('update', $level);
        }

        $institutionUuid = $this->input('institution_uuid');
        if (is_string($institutionUuid) && $institutionUuid !== '') {
            $institution = Institution::query()->where('uuid', $institutionUuid)->first();
            if ($institution instanceof Institution) {
                return $user->can('create', [EducationLevel::class, $institution]);
            }
        }

        return $user->can('create', EducationLevel::class);
    }

    protected function prepareForValidation(): void
    {
        $merge = [
            'name' => trim((string) $this->input('name', '')),
            'name_ur' => trim((string) $this->input('name_ur', '')),
            'reason' => is_string($this->input('reason')) ? trim($this->input('reason')) : null,
        ];
        if ($this->has('code')) {
            $merge['code'] = strtoupper(trim((string) $this->input('code', '')));
        }
        $this->merge($merge);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isUpdate = $this->route('level') instanceof EducationLevel;

        return [
            'institution_uuid' => $isUpdate ? ['nullable', 'string'] : ['required', 'string', new TenantExists(Institution::class)],
            'code' => $isUpdate ? ['nullable', 'string', 'max:10'] : ['required', 'string', 'max:10', 'regex:/^[A-Z0-9_-]+$/'],
            'name' => ['required', 'string', 'max:100'],
            'name_ur' => ['required', 'string', 'max:100'],
            'display_order' => ['required', 'integer', 'min:1', 'max:999'],
            'stage' => ['required', 'string', Rule::enum(EducationStage::class)],
            'track' => ['required', 'string', Rule::enum(AcademicTrack::class)],
            'grade_equivalent' => ['nullable', 'integer', 'min:1', 'max:16'],
            'is_external_exam_level' => ['nullable', 'boolean'],
            'has_board_assessment' => ['nullable', 'boolean'],
            'student_login_default' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
