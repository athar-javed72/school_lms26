<?php

declare(strict_types=1);

namespace Modules\ImportExport\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Modules\Core\Contracts\ImportExport\ImportDefinition;

final class ImportTemplateWorkbook implements Export, WithMultipleSheets
{
    public function __construct(
        private readonly ImportDefinition $definition,
        private readonly string $locale,
    ) {}

    /**
     * @return array<int, ImportTemplateDataSheet|ImportTemplateInstructionsSheet>
     */
    public function sheets(): array
    {
        return [
            new ImportTemplateDataSheet($this->definition, $this->locale),
            new ImportTemplateInstructionsSheet($this->definition),
        ];
    }
}
