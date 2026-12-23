<?php

declare(strict_types=1);

namespace Modules\Notification\Data;

use Modules\Identity\Models\User;
use Modules\Notification\Enums\NotificationChannel;

/**
 * One person to notify. $address is the explicit destination (e.g. an OTP target);
 * $email and $mobile let one recipient be reached on several channels.
 */
final readonly class ResolvedRecipient
{
    public function __construct(
        public ?int $userId,
        public string $recipientType,
        public int $recipientId,
        public string $address,
        public ?string $locale = null,
        public ?string $email = null,
        public ?string $mobile = null,
    ) {}

    public static function fromUser(User $user): self
    {
        $email = is_string($user->email) && $user->email !== '' ? $user->email : null;
        $mobile = is_string($user->mobile_e164) && $user->mobile_e164 !== '' ? $user->mobile_e164 : null;

        return new self(
            userId: (int) $user->id,
            recipientType: 'user',
            recipientId: (int) $user->id,
            address: $mobile ?? $email ?? '',
            locale: $user->locale !== '' ? $user->locale : null,
            email: $email,
            mobile: $mobile,
        );
    }

    /**
     * Destination for a channel, or null when the recipient cannot be reached on it.
     */
    public function addressFor(NotificationChannel $channel): ?string
    {
        return match ($channel) {
            NotificationChannel::Sms, NotificationChannel::Whatsapp => $this->mobile
                ?? ($this->looksLikePhone($this->address) ? $this->address : null),
            NotificationChannel::Email => $this->email
                ?? (str_contains($this->address, '@') ? $this->address : null),
            NotificationChannel::InApp, NotificationChannel::Push => $this->userId !== null
                ? 'user:'.$this->userId
                : null,
        };
    }

    /**
     * Identity used to collapse duplicates (staff who are also guardians get one message per channel).
     */
    public function identityKey(): string
    {
        return $this->userId !== null
            ? 'user:'.$this->userId
            : $this->recipientType.':'.$this->recipientId.':'.$this->address;
    }

    private function looksLikePhone(string $value): bool
    {
        return preg_match('/^\+?[0-9][0-9\s\-]{6,19}$/', $value) === 1;
    }
}
