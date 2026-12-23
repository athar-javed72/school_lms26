<?php

declare(strict_types=1);

namespace Modules\Notification\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;
use Modules\Notification\Actions\SaveNotificationProvider;

/**
 * SCR-PLT-016 platform SMS fallback provider (DEC-243): platform super admin only.
 */
final class UpdatePlatformSmsProviderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && Gate::forUser($user)->allows('platform.organization.manage');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'driver' => ['required', 'string', 'in:'.implode(',', SaveNotificationProvider::drivers())],
            'sender' => ['nullable', 'string', 'max:20'],
            'is_active' => ['nullable', 'boolean'],
            'rate_limit_per_minute' => ['nullable', 'integer', 'min:1', 'max:6000'],
            'credentials' => ['nullable', 'string', 'max:20000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $raw = $this->input('credentials');
            if (! is_string($raw) || trim($raw) === '') {
                return;
            }

            $decoded = json_decode($raw, true);
            if (! is_array($decoded) || array_is_list($decoded)) {
                $validator->errors()->add('credentials', (string) __('notification::errors.provider_credentials_json'));
            }
        });
    }

    /**
     * @return array<string, mixed>|null null when left blank
     */
    public function credentials(): ?array
    {
        $raw = $this->validated('credentials');
        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        /** @var array<string, mixed>|null $decoded */
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }

    public function sender(): ?string
    {
        $sender = $this->validated('sender');

        return is_string($sender) ? $sender : null;
    }

    public function rateLimit(): ?int
    {
        $rate = $this->validated('rate_limit_per_minute');

        return is_numeric($rate) ? (int) $rate : null;
    }
}
