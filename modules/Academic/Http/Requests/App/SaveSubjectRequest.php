<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Academic\Enums\SubjectType;
use Modules\Academic\Models\Subject;
use Modules\Core\Rules\TenantExists;
use Modules\Organization\Models\Department;
use Modules\Organization\Models\Institution;

final class SaveSubjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        $subject = $this->route('subject');
        if ($subject instanceof Subject) {
            return $user->can('update', $subject);
        }

        $institutionUuid = $this->input('institution_uuid');
        if (is_string($institutionUuid) && $institutionUuid !== '') {
            $institution = Institution::query()->where('uuid', $institutionUuid)->first();
            if ($institution instanceof Institution) {
                return $user->can('create', [Subject::class, $institution]);
            }
        }

        return $user->can('create', Subject::class);
    }

    protected function prepareForValidation(): void
    {
        $merge = [
            'name' => trim((string) $this->input('name', '')),
            'name_ur' => trim((string) $this->input('name_ur', '')),
            'components_input' => trim((string) $this->input('components_input', '')),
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
        $isUpdate = $this->route('subject') instanceof Subject;

        return [
            'institution_uuid' => $isUpdate ? ['nullable', 'string'] : ['required', 'string', new TenantExists(Institution::class)],
            'code' => $isUpdate ? ['nullable', 'string', 'max:20'] : ['required', 'string', 'max:20', 'regex:/^[A-Z0-9_-]+$/'],
            'name' => ['required', 'string', 'max:100'],
            'name_ur' => ['required', 'string', 'max:100'],
            'type' => ['required', 'string', Rule::enum(SubjectType::class)],
            'components_input' => ['required', 'string', 'max:1000'],
            'is_board_subject' => ['nullable', 'boolean'],
            'department_uuid' => ['nullable', 'string', new TenantExists(Department::class)],
            'color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'is_active' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
