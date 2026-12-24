<?php

declare(strict_types=1);

namespace Modules\ImportExport\Services;

use Maatwebsite\Excel\Excel;
use Modules\Core\Contracts\ImportExport\ImportDefinition;
use Modules\ImportExport\Exports\ImportTemplateWorkbook;

/**
 * Generates downloadable XLSX import templates with localized headers,
 * a hidden column-key row, dropdown validations, and bilingual instructions.
 */
final class TemplateBuilder
{
    public function __construct(
        private readonly Excel $excel,
    ) {}

    public function build(ImportDefinition $definition, string $locale = 'en'): string
    {
        $normalizedLocale = $locale === 'ur' ? 'ur' : 'en';
        $workbook = new ImportTemplateWorkbook($definition, $normalizedLocale);

        return $this->excel->raw($workbook, Excel::XLSX);
    }

    public function filename(ImportDefinition $definition, string $locale = 'en'): string
    {
        $suffix = $locale === 'ur' ? 'ur' : 'en';

        return "{$definition->key()}-template-{$suffix}.xlsx";
    }
}
