<?php

declare(strict_types=1);

namespace Modules\Academic\Services;

use Modules\Academic\Contracts\ClassSubjectRemovalCheck;
use Modules\Academic\Contracts\ClassSubjectRemovalCheckRegistry;
use Modules\Academic\Models\ClassSubject;

final class ClassSubjectRemovalCheckRegistryService implements ClassSubjectRemovalCheckRegistry
{
    /** @var array<string, ClassSubjectRemovalCheck> */
    private array $checks = [];

    public function register(ClassSubjectRemovalCheck $check): void
    {
        $this->checks[$check->key()] = $check;
    }

    public function all(): array
    {
        return array_values($this->checks);
    }

    public function check(ClassSubject $classSubject): array
    {
        $reasons = [];
        foreach ($this->checks as $check) {
            $reason = $check->check($classSubject);
            if ($reason !== null && $reason !== '') {
                $reasons[] = $reason;
            }
        }

        return $reasons;
    }
}
