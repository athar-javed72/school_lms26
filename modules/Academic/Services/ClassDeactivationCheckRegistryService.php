<?php

declare(strict_types=1);

namespace Modules\Academic\Services;

use Modules\Academic\Contracts\ClassDeactivationCheck;
use Modules\Academic\Contracts\ClassDeactivationCheckRegistry;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\Section;

final class ClassDeactivationCheckRegistryService implements ClassDeactivationCheckRegistry
{
    /** @var array<string, ClassDeactivationCheck> */
    private array $checks = [];

    public function register(ClassDeactivationCheck $check): void
    {
        $this->checks[$check->key()] = $check;
    }

    public function all(): array
    {
        return array_values($this->checks);
    }

    public function checkClass(AcademicClass $class): array
    {
        $reasons = [];
        foreach ($this->checks as $check) {
            $reason = $check->checkClass($class);
            if ($reason !== null && $reason !== '') {
                $reasons[] = $reason;
            }
        }

        return $reasons;
    }

    public function checkSection(Section $section): array
    {
        $reasons = [];
        foreach ($this->checks as $check) {
            $reason = $check->checkSection($section);
            if ($reason !== null && $reason !== '') {
                $reasons[] = $reason;
            }
        }

        return $reasons;
    }
}
