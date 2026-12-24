<?php

declare(strict_types=1);

namespace Modules\Notification\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * SCR-NTF-002: a user only ever edits their own preferences, so any signed-in user is authorized.
 */
final class SaveNotificationPreferencesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Event keys contain dots, so the nested matrix is not validated with wildcard rules;
     * the action only reads known event and channel pairs from it.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'channels' => ['nullable', 'array'],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function matrix(): array
    {
        $channels = $this->validated('channels');
        if (! is_array($channels)) {
            return [];
        }

        $matrix = [];
        foreach ($channels as $event => $byChannel) {
            if (is_string($event) && is_array($byChannel)) {
                /** @var array<string, mixed> $byChannel */
                $matrix[$event] = $byChannel;
            }
        }

        return $matrix;
    }
}
