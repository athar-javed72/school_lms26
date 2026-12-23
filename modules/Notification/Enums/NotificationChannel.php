<?php

declare(strict_types=1);

namespace Modules\Notification\Enums;

enum NotificationChannel: string
{
    case Sms = 'sms';
    case Email = 'email';
    case Whatsapp = 'whatsapp';
    case InApp = 'in_app';
    case Push = 'push';

    public function label(): string
    {
        return __("notification::enums.channel.{$this->value}");
    }

    /**
     * WhatsApp arrives in R2 and push in R3; the engine skips them until then.
     */
    public function isSupported(): bool
    {
        return in_array($this, [self::Sms, self::Email, self::InApp], true);
    }

    public function respectsQuietHours(): bool
    {
        return in_array($this, [self::Sms, self::Whatsapp], true);
    }

    /**
     * @return list<self>
     */
    public static function supported(): array
    {
        return array_values(array_filter(self::cases(), static fn (self $channel): bool => $channel->isSupported()));
    }
}
