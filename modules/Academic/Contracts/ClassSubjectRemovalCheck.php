<?php

declare(strict_types=1);

namespace Modules\Academic\Contracts;

use Modules\Academic\Models\ClassSubject;

/**
 * Contributed checks (e.g. Student subject registrations in P04.1) that may block
 * removing a class subject. Return a translated reason to block, or null.
 */
interface ClassSubjectRemovalCheck
{
    public function key(): string;

    public function check(ClassSubject $classSubject): ?string;
}
