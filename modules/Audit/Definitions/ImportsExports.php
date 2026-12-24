<?php

declare(strict_types=1);

namespace Modules\Audit\Definitions;

use Modules\Audit\Contributions\AuditLogExportDefinition;

final class ImportsExports
{
    /**
     * @return array{imports: list<class-string>, exports: list<class-string>}
     */
    public static function definitions(): array
    {
        return [
            'imports' => [],
            'exports' => [
                AuditLogExportDefinition::class,
            ],
        ];
    }
}
