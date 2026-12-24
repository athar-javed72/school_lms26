<?php

declare(strict_types=1);

namespace Modules\Notification\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Notification\Models\NotificationTemplate;

final class UpdateNotificationTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', NotificationTemplate::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'en' => ['required', 'array'],
            'en.subject' => ['nullable', 'string', 'max:200'],
            'en.body' => ['required', 'string', 'max:5000'],
            'ur' => ['required', 'array'],
            'ur.subject' => ['nullable', 'string', 'max:200'],
            'ur.body' => ['required', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, array{subject: string|null, body: string}>
     */
    public function texts(): array
    {
        $texts = [];
        foreach (['en', 'ur'] as $locale) {
            $subject = $this->validated("{$locale}.subject");
            $texts[$locale] = [
                'subject' => is_string($subject) ? $subject : null,
                'body' => (string) $this->validated("{$locale}.body"),
            ];
        }

        return $texts;
    }
}
