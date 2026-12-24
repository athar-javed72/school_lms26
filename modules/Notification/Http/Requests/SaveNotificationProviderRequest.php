<?php

declare(strict_types=1);

namespace Modules\Notification\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Services\OutboundUrlGuard;
use Modules\Notification\Actions\SaveNotificationProvider;
use Modules\Notification\Models\NotificationProvider;

/**
 * SCR-NTF-006 create/update. Credentials arrive as a JSON object that is never echoed back:
 * on update a blank field keeps the stored credentials.
 */
final class SaveNotificationProviderRequest extends FormRequest
{
    private ?NotificationProvider $resolvedProvider = null;

    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        $provider = $this->provider();

        return $provider === null
            ? $user->can('create', NotificationProvider::class)
            : $user->can('update', $provider);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $creating = $this->route('provider') === null;

        return [
            'name' => ['required', 'string', 'max:100'],
            'driver' => ['required', 'string', 'in:'.implode(',', SaveNotificationProvider::drivers())],
            'sender' => ['nullable', 'string', 'max:20'],
            'is_primary' => ['nullable', 'boolean'],
            'is_fallback' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'rate_limit_per_minute' => ['nullable', 'integer', 'min:1', 'max:6000'],
            'credentials' => [$creating && $this->input('driver') === 'http' ? 'required' : 'nullable', 'string', 'max:20000'],
            'webhook_token' => ['nullable', 'string', 'min:16', 'max:200'],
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

            $existingUrl = $this->provider()?->credentials['url'] ?? null;
            $rawUrl = is_array($decoded) && is_string($decoded['url'] ?? null) && trim($decoded['url']) !== ''
                ? $decoded['url']
                : $existingUrl;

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

    public function provider(): ?NotificationProvider
    {
        $uuid = $this->route('provider');
        if (! is_string($uuid) || $uuid === '') {
            return null;
        }

        return $this->resolvedProvider ??= NotificationProvider::query()->where('uuid', $uuid)->firstOrFail();
    }

    /**
     * @return array{name: string, driver: string, sender_id: string|null, is_primary: bool, is_fallback: bool, is_active: bool, rate_limit_per_minute: int|null}
     */
    public function providerAttributes(): array
    {
        $rate = $this->validated('rate_limit_per_minute');
        $sender = $this->validated('sender');

        return [
            'name' => (string) $this->validated('name'),
            'driver' => (string) $this->validated('driver'),
            'sender_id' => is_string($sender) ? $sender : null,
            'is_primary' => $this->boolean('is_primary'),
            'is_fallback' => $this->boolean('is_fallback'),
            'is_active' => $this->boolean('is_active'),
            'rate_limit_per_minute' => is_numeric($rate) ? (int) $rate : null,
        ];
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

        $decoded = json_decode($raw, true);

        /** @var array<string, mixed>|null $result */
        $result = is_array($decoded) ? $decoded : null;

        return $result;
    }

    public function webhookToken(): ?string
    {
        $token = $this->validated('webhook_token');

        return is_string($token) && $token !== '' ? $token : null;
    }
}
