<?php

declare(strict_types=1);

namespace Modules\Notification\Http\Requests;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Services\OutboundUrlGuard;
use Modules\Notification\Actions\SaveNotificationProvider;
use Modules\Notification\Services\SmsGatewayFactory;
use Modules\Settings\Models\PlatformSetting;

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
            $decoded = null;

            if (is_string($raw) && trim($raw) !== '') {
                $decoded = json_decode($raw, true);
                if (! is_array($decoded) || array_is_list($decoded)) {
                    $validator->errors()->add('credentials', (string) __('notification::errors.provider_credentials_json'));

                    return;
                }
            }

            if ($this->input('driver') !== 'http') {
                return;
            }

            $rawUrl = is_array($decoded) && is_string($decoded['url'] ?? null) && trim($decoded['url']) !== ''
                ? $decoded['url']
                : $this->existingUrl();

            if (! is_string($rawUrl) || trim($rawUrl) === '') {
                $validator->errors()->add('credentials', (string) __('notification::errors.provider_url_required'));

                return;
            }

            try {
                app(OutboundUrlGuard::class)->validate($rawUrl);
            } catch (DomainRuleViolation $violation) {
                $validator->errors()->add('credentials', $violation->translatedMessage());
            }
        });
    }

    private function existingUrl(): ?string
    {
        $stored = PlatformSetting::query()->where('setting_key', SmsGatewayFactory::PLATFORM_SETTING_KEY)->value('value');
        if (! is_array($stored)) {
            return null;
        }

        $credentials = $stored['credentials'] ?? null;
        if (is_string($credentials) && $credentials !== '') {
            try {
                $credentials = Crypt::decryptString($credentials);
            } catch (DecryptException) {
                // Plain JSON.
            }
            $credentials = json_decode($credentials, true);
        }

        $url = is_array($credentials) ? ($credentials['url'] ?? null) : null;

        return is_string($url) && trim($url) !== '' ? $url : null;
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
