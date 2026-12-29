<?php

declare(strict_types=1);

namespace Modules\Academic\Contracts;

use Modules\Academic\Models\ClassSubject;

interface ClassSubjectRemovalCheckRegistry
{
    public function register(ClassSubjectRemovalCheck $check): void;

    /**
     * @return list<ClassSubjectRemovalCheck>
     */
    public function all(): array;

    /**
     * @return list<string> Translated refusal reasons (empty when removal is allowed).
     */
    public function check(ClassSubject $classSubject): array;
}
