<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Academic\Models\AcademicSession;

final class CloseSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $session = $this->route('session');

        return $session instanceof AcademicSession && ($this->user()?->can('manage', $session) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'reason' => trim((string) $this->input('reason', '')),
            'confirm_name' => trim((string) $this->input('confirm_name', '')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $session = $this->route('session');
        $expected = $session instanceof AcademicSession ? $session->name : '';

        return [
            'confirm_name' => ['required', 'string', Rule::in([$expected])],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'confirm_name.required' => __('academic::errors.session_confirm_name_mismatch'),
            'confirm_name.in' => __('academic::errors.session_confirm_name_mismatch'),
        ];
    }
}
