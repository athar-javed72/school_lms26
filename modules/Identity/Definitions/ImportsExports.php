<?php

declare(strict_types=1);

namespace Modules\Identity\Definitions;

use Modules\Identity\Contributions\UsersImportDefinition;

final class ImportsExports
{
    /**
     * @return array{imports: list<class-string>, exports: list<class-string>}
     */
    public static function definitions(): array
    {
        return [
            'imports' => [
                UsersImportDefinition::class,
            ],
            'exports' => [],
        ];
    }
}
