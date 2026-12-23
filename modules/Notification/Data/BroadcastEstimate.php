<?php

declare(strict_types=1);

namespace Modules\Notification\Data;

/**
 * Pre-publish estimate shown on SCR-NTF-009: recipients per channel, SMS segments and credits.
 */
final readonly class BroadcastEstimate
{
    /**
     * @param  array<string, int>  $recipientsByChannel  channel value => reachable recipients
     */
    public function __construct(
        public int $recipients,
        public array $recipientsByChannel,
        public int $segmentsEnglish,
        public int $segmentsUrdu,
        public bool $englishIsUnicode,
        public int $totalSegments,
        public ?int $remainingCredits,
    ) {}

    public function exceedsCredits(): bool
    {
        return $this->remainingCredits !== null && $this->totalSegments > $this->remainingCredits;
    }

    public function reachable(string $channel): int
    {
        return $this->recipientsByChannel[$channel] ?? 0;
    }
}
