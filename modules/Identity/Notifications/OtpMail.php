<?php

declare(strict_types=1);

namespace Modules\Identity\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Modules\Identity\Enums\OtpPurpose;
use Modules\Identity\Models\User;
use Modules\Identity\Services\ActivationLink;

final class OtpMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly string $code,
        public readonly OtpPurpose $purpose,
        public readonly ?User $user = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('identity::mail.otp.subject', [
                'product' => config('darsora.product_name'),
            ]),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'identity::mail.otp',
            with: [
                'code' => $this->code,
                'purpose' => $this->purpose,
                'user' => $this->user,
                'ttlMinutes' => 5,
                'activationUrl' => $this->purpose === OtpPurpose::Activation
                    ? app(ActivationLink::class)->forUser($this->user)
                    : null,
            ],
        );
    }
}
