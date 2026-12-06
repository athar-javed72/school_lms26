<?php

declare(strict_types=1);

namespace Modules\Core\Support\History;

use Modules\Core\Contracts\History\RecordHistoryRegistry as RecordHistoryRegistryContract;
use Modules\Core\Contracts\History\RecordHistorySubject;

final class RecordHistoryRegistry implements RecordHistoryRegistryContract
{
    /**
     * @var array<string, RecordHistorySubject>
     */
    private array $subjects = [];

    public function register(RecordHistorySubject $subject): void
    {
        $this->subjects[$subject->type()] = $subject;
    }

    public function find(string $type): ?RecordHistorySubject
    {
        return $this->subjects[$type] ?? null;
    }
}
