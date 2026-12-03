<?php

declare(strict_types=1);

namespace Modules\Identity\Adapters;

use Illuminate\Support\Facades\Mail;
use Modules\Identity\Contracts\OtpDelivery;
use Modules\Identity\Enums\OtpChannel;
use Modules\Identity\Enums\OtpPurpose;
use Modules\Identity\Models\User;
use Modules\Identity\Notifications\OtpMail;
use Modules\Identity\Notifications\PasswordChangedMail;

final class EmailOtpDelivery implements OtpDelivery
{
    public function send(
        string $destination,
        string $code,
        OtpPurpose $purpose,
        OtpChannel $channel,
        ?User $user = null,
    ): void {
        if ($channel !== OtpChannel::Email) {
            return;
        }

        if ($purpose === OtpPurpose::PasswordChanged) {
            Mail::to($destination)->send(new PasswordChangedMail($user));

            return;
        }

        Mail::to($destination)->send(new OtpMail(
            code: $code,
            purpose: $purpose,
            user: $user,
        ));
    }
}
