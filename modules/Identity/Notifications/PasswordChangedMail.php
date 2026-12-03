<?php

declare(strict_types=1);

namespace Modules\Identity\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Modules\Identity\Models\User;

final class PasswordChangedMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly ?User $user = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('identity::mail.password_changed.subject', [
                'product' => config('darsora.product_name'),
            ]),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'identity::mail.password-changed',
            with: [
                'user' => $this->user,
                'product' => config('darsora.product_name'),
            ],
        );
    }
}
