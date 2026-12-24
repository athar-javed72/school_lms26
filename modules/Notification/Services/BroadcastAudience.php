<?php

declare(strict_types=1);

namespace Modules\Notification\Services;

use Modules\Core\Tenancy\Tenancy;
use Modules\Notification\Data\BroadcastEstimate;
use Modules\Notification\Data\ResolvedRecipient;
use Modules\Notification\Enums\NotificationChannel;

/**
 * SCR-NTF-009 audience in R1: active staff holding the chosen roles whose assignment covers the branch.
 * Guardian and student audiences join in PH-04.
 */
final class BroadcastAudience
{
    public function __construct(
        private readonly RoleHolderLookup $roles,
        private readonly SmsSegmentCounter $segments,
        private readonly SmsCreditGuard $credits,
        private readonly TenantRunner $tenants,
    ) {}

    /**
     * @param  list<string>  $roleSlugs
     * @return list<ResolvedRecipient>
     */
    public function recipients(array $roleSlugs, ?int $branchId): array
    {
        $unique = [];
        foreach ($this->roles->recipients($roleSlugs, $branchId) as $recipient) {
            $unique[$recipient->identityKey()] ??= $recipient;
        }

        return array_values($unique);
    }

    /**
     * @param  list<string>  $roleSlugs
     * @param  list<NotificationChannel>  $channels
     */
    public function estimate(array $roleSlugs, ?int $branchId, array $channels, string $message, ?string $messageUrdu): BroadcastEstimate
    {
        $organizationId = Tenancy::current()->requireOrganization();
        $recipients = $this->recipients($roleSlugs, $branchId);
        $urduMessage = $messageUrdu !== null && trim($messageUrdu) !== '' ? $messageUrdu : $message;

        $segmentsEnglish = $this->segments->segments(trim($message));
        $segmentsUrdu = $this->segments->segments(trim($urduMessage));
        $defaultLocale = $this->tenants->defaultLocale($organizationId);

        $byChannel = [];
        $totalSegments = 0;

        foreach ($channels as $channel) {
            $byChannel[$channel->value] = 0;
        }

        foreach ($recipients as $recipient) {
            foreach ($channels as $channel) {
                $address = $recipient->addressFor($channel);
                if ($address === null || $address === '') {
                    continue;
                }

                $byChannel[$channel->value]++;

                if ($channel === NotificationChannel::Sms) {
                    $locale = $recipient->locale ?? $defaultLocale;
                    $totalSegments += str_starts_with(mb_strtolower($locale), 'ur') ? $segmentsUrdu : $segmentsEnglish;
                }
            }
        }

        return new BroadcastEstimate(
            recipients: count($recipients),
            recipientsByChannel: $byChannel,
            segmentsEnglish: $segmentsEnglish,
            segmentsUrdu: $segmentsUrdu,
            englishIsUnicode: $this->segments->isUnicode($message),
            totalSegments: $totalSegments,
            remainingCredits: $this->credits->remaining($organizationId),
        );
    }
}
