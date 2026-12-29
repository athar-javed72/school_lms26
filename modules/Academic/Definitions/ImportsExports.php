<?php

declare(strict_types=1);

namespace Modules\Academic\Definitions;

use Modules\Academic\Contributions\ClassesAndSectionsImportDefinition;
use Modules\Academic\Contributions\SubjectsImportDefinition;

final class ImportsExports
{
    /**
     * @return array{imports: list<class-string>, exports: list<class-string>}
     */
    public static function definitions(): array
    {
        return [
            'imports' => [
                SubjectsImportDefinition::class,
                ClassesAndSectionsImportDefinition::class,
            ],
            'exports' => [],
        ];
    }
}
