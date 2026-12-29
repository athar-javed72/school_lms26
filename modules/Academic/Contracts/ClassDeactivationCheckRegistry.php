<?php

declare(strict_types=1);

namespace Modules\Academic\Contracts;

use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\Section;

interface ClassDeactivationCheckRegistry
{
    public function register(ClassDeactivationCheck $check): void;

    /**
     * @return list<ClassDeactivationCheck>
     */
    public function all(): array;

    /**
     * @return list<string> Translated refusal reasons (empty when deactivation is allowed).
     */
    public function checkClass(AcademicClass $class): array;

    /**
     * @return list<string> Translated refusal reasons (empty when deactivation is allowed).
     */
    public function checkSection(Section $section): array;
}
