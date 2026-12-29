<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Models\StudyGroup;
use Modules\Core\Rules\TenantExists;
use Modules\Organization\Models\Institution;

final class SaveStudyGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        $group = $this->route('group');
        if ($group instanceof StudyGroup) {
            return $user->can('update', $group);
        }

        $institutionUuid = $this->input('institution_uuid');
        if (is_string($institutionUuid) && $institutionUuid !== '') {
            $institution = Institution::query()->where('uuid', $institutionUuid)->first();
            if ($institution instanceof Institution) {
                return $user->can('create', [StudyGroup::class, $institution]);
            }
        }

        return $user->can('create', StudyGroup::class);
    }

    protected function prepareForValidation(): void
    {
        $merge = [
            'name' => trim((string) $this->input('name', '')),
            'name_ur' => trim((string) $this->input('name_ur', '')),
            'short_name' => is_string($this->input('short_name')) ? trim($this->input('short_name')) : null,
            'short_name_ur' => is_string($this->input('short_name_ur')) ? trim($this->input('short_name_ur')) : null,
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
        $isUpdate = $this->route('group') instanceof StudyGroup;

        return [
            'institution_uuid' => $isUpdate ? ['nullable', 'string'] : ['required', 'string', new TenantExists(Institution::class)],
            'code' => $isUpdate ? ['nullable', 'string', 'max:20'] : ['required', 'string', 'max:20', 'regex:/^[A-Z0-9_-]+$/'],
            'name' => ['required', 'string', 'max:100'],
            'name_ur' => ['required', 'string', 'max:100'],
            'short_name' => ['nullable', 'string', 'max:60'],
            'short_name_ur' => ['nullable', 'string', 'max:60'],
            'track' => ['required', 'string', Rule::enum(AcademicTrack::class)],
            'is_active' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
