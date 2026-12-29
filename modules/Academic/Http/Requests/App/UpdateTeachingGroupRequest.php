<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Academic\Models\TeachingGroup;
use Modules\Core\Rules\BranchExists;
use Modules\Organization\Models\Room;

final class UpdateTeachingGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        $group = $this->route('teachingGroup');

        return $group instanceof TeachingGroup && ($this->user()?->can('update', $group) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name', '')),
            'room_uuid' => is_string($this->input('room_uuid')) && trim($this->input('room_uuid')) !== '' ? trim($this->input('room_uuid')) : null,
            'capacity' => $this->input('capacity') === '' ? null : $this->input('capacity'),
            'reason' => is_string($this->input('reason')) ? trim($this->input('reason')) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'room_uuid' => ['nullable', 'string', new BranchExists(Room::class)],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
