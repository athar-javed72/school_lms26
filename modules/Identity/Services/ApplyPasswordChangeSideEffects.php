<?php

declare(strict_types=1);

namespace Modules\Identity\Services;

use Illuminate\Support\Str;
use Modules\Core\Contracts\Audit\LoginEventRecorder;
use Modules\Core\Data\LoginEventEntry;
use Modules\Core\Enums\LoginEventType;
use Modules\Identity\Contracts\OtpDelivery;
use Modules\Identity\Enums\OtpChannel;
use Modules\Identity\Enums\OtpPurpose;
use Modules\Identity\Models\User;
use Modules\Identity\Queries\SessionAdminRepository;

final class ApplyPasswordChangeSideEffects
{
    public function __construct(
        private readonly SessionAdminRepository $sessions,
        private readonly OrganizationPasswordBroker $broker,
        private readonly OtpDelivery $otpDelivery,
        private readonly LoginEventRecorder $loginEventRecorder,
    ) {}

    /**
     * Rotate remember token, revoke other (or all) sessions, invalidate reset tokens,
     * notify via OtpDelivery email, and record a login_events row.
     *
     * @param  string|null  $keepSessionId  Current session to keep when the user changed their own password; null deletes all.
     */
    public function handle(User $user, ?string $keepSessionId = null, string $portal = 'app'): void
    {
        $user->forceFill([
            'remember_token' => Str::random(60),
        ])->save();

        if ($keepSessionId !== null && $keepSessionId !== '') {
            $this->sessions->deleteOtherSessionsForUser((int) $user->id, $keepSessionId);
        } else {
            $this->sessions->deleteSessionsForUser((int) $user->id);
        }

        $this->broker->invalidateForUser($user);

        if (is_string($user->email) && $user->email !== '') {
            $this->otpDelivery->send(
                destination: $user->email,
                code: '',
                purpose: OtpPurpose::PasswordChanged,
                channel: OtpChannel::Email,
                user: $user,
            );
        }

        $identifier = null;
        foreach (['email', 'mobile_e164', 'username'] as $attribute) {
            $value = $user->getAttribute($attribute);
            if (is_string($value) && $value !== '') {
                $identifier = $value;
                break;
            }
        }

        $this->loginEventRecorder->record(new LoginEventEntry(
            event: LoginEventType::PasswordChanged,
            organizationId: $user->organization_id,
            userId: (int) $user->id,
            identifier: $identifier,
            portal: $portal,
        ));
    }
}
