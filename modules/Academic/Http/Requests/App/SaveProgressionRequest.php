<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Models\EducationLevel;
use Modules\Core\Rules\TenantExists;

final class SaveProgressionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        $fromUuid = $this->input('from_level_uuid');
        if (is_string($fromUuid) && $fromUuid !== '') {
            $from = EducationLevel::query()->where('uuid', $fromUuid)->with('institution')->first();
            if ($from instanceof EducationLevel && $from->institution !== null) {
                return $user->can('create', [EducationLevel::class, $from->institution]);
            }
        }

        return $user->can('create', EducationLevel::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from_level_uuid' => ['required', 'string', new TenantExists(EducationLevel::class)],
            'to_level_uuid' => ['required', 'string', 'different:from_level_uuid', new TenantExists(EducationLevel::class)],
            'track' => ['required', 'string', Rule::enum(AcademicTrack::class)],
            'is_default' => ['nullable', 'boolean'],
        ];
    }
}
