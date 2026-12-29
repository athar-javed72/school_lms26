<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Academic\Enums\SectionWing;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\Section;
use Modules\Core\Rules\BranchExists;
use Modules\Organization\Models\Room;
use Modules\Organization\Models\Shift;

final class StoreSectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $academicClass = $this->route('academicClass');

        return $academicClass instanceof AcademicClass && ($this->user()?->can('create', [Section::class, $academicClass]) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name', '')),
            'shift_uuid' => is_string($this->input('shift_uuid')) && trim($this->input('shift_uuid')) !== '' ? trim($this->input('shift_uuid')) : null,
            'wing' => is_string($this->input('wing')) && trim($this->input('wing')) !== '' ? strtolower(trim($this->input('wing'))) : null,
            'room_uuid' => is_string($this->input('room_uuid')) && trim($this->input('room_uuid')) !== '' ? trim($this->input('room_uuid')) : null,
            'reason' => is_string($this->input('reason')) ? trim($this->input('reason')) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:30'],
            'capacity' => ['required', 'integer', 'min:1', 'max:65535'],
            'shift_uuid' => ['nullable', 'string', new BranchExists(Shift::class)],
            'wing' => ['nullable', 'string', Rule::enum(SectionWing::class)],
            'room_uuid' => ['nullable', 'string', new BranchExists(Room::class)],
            'display_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
