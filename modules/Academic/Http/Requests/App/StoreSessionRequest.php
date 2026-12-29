<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Models\AcademicSession;
use Modules\Core\Rules\TenantExists;
use Modules\Organization\Models\Institution;

final class StoreSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        $institutionUuid = $this->input('institution_uuid');
        if (is_string($institutionUuid) && $institutionUuid !== '') {
            $institution = Institution::query()->where('uuid', $institutionUuid)->first();
            if ($institution instanceof Institution) {
                return $user->can('create', [AcademicSession::class, $institution]);
            }
        }

        return $user->can('create', AcademicSession::class);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name', '')),
            'reason' => is_string($this->input('reason')) ? trim($this->input('reason')) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'institution_uuid' => ['required', 'string', new TenantExists(Institution::class)],
            'track' => ['required', 'string', Rule::enum(AcademicTrack::class)],
            'name' => ['required', 'string', 'max:30'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after:starts_on'],
            'admission_opens_on' => ['nullable', 'date'],
            'admission_closes_on' => ['nullable', 'date', 'after_or_equal:admission_opens_on'],
            'promotion_date' => ['nullable', 'date'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
