<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Organization\Enums\InstitutionCurriculum;

final class SaveAcademicOnboardingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('organization.onboarding.manage') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'institutions' => ['nullable', 'array'],
            'institutions.*.curriculum' => ['nullable', 'string', Rule::enum(InstitutionCurriculum::class)],
            'institutions.*.apply_template' => ['nullable', 'boolean'],
            'institutions.*.session_name' => ['nullable', 'string', 'max:30'],
            'institutions.*.starts_on' => ['nullable', 'date'],
            'institutions.*.ends_on' => ['nullable', 'date'],
            'class_pairs' => ['nullable', 'array'],
            'class_pairs.*' => ['string'],
            'section_name' => ['nullable', 'string', 'max:30'],
            'section_capacity' => ['nullable', 'integer', 'min:1', 'max:65535'],
        ];
    }
}
