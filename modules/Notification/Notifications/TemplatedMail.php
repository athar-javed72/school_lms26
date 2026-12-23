<?php

declare(strict_types=1);

namespace Modules\Notification\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Email channel of the engine: a rendered template inside the branded mail layout.
 * Sent synchronously from SendDispatch, which already runs on the notifications queue.
 */
final class TemplatedMail extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly string $subjectLine,
        public readonly string $bodyText,
        public readonly string $messageLocale = 'en',
        public readonly ?string $actionUrl = null,
        public readonly ?string $eventKey = null,
    ) {
        $this->locale($messageLocale);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->subjectLine !== '' ? $this->subjectLine : (string) config('darsora.product_name', 'Darsora'),
            tags: $this->eventKey !== null ? ['notification', $this->eventKey] : ['notification'],
        );
    }

    public function content(): Content
    {
        $paragraphs = array_values(array_filter(
            array_map('trim', preg_split('/\R{2,}/u', $this->bodyText) ?: []),
            static fn (string $paragraph): bool => $paragraph !== '',
        ));

        return new Content(
            markdown: 'notification::mail.templated',
            with: [
                'paragraphs' => $paragraphs,
                'actionUrl' => $this->actionUrl,
                'rtl' => $this->messageLocale === 'ur',
            ],
        );
    }
}
