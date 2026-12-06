<?php

declare(strict_types=1);

namespace Modules\Core\Contracts\History;

interface RecordHistoryRegistry
{
    public function register(RecordHistorySubject $subject): void;

    public function find(string $type): ?RecordHistorySubject;
}
