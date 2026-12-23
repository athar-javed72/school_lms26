<?php

declare(strict_types=1);

namespace Modules\Notification\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Notification\Models\NotificationRule;

final class UpdateNotificationRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', NotificationRule::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'is_enabled' => ['nullable', 'boolean'],
            'quiet_hours_exempt' => ['nullable', 'boolean'],
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => ['string', 'max:20'],
            'recipients' => ['nullable', 'array'],
            'recipients.*' => ['string', 'max:60'],
        ];
    }

    /**
     * @return list<string>
     */
    public function channels(): array
    {
        return $this->strings('channels');
    }

    /**
     * @return list<string>
     */
    public function recipients(): array
    {
        return $this->strings('recipients');
    }

    /**
     * @return list<string>
     */
    private function strings(string $key): array
    {
        $values = $this->validated($key);

        return is_array($values) ? array_values(array_filter($values, 'is_string')) : [];
    }
}
