<?php

declare(strict_types=1);

namespace Modules\ImportExport\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Modules\ImportExport\Services\FormulaGuard;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\RichText\RichText;

final class ErrorRowsExport extends DefaultValueBinder implements FromArray, WithCustomValueBinder, WithHeadings, WithStrictNullComparison
{
    /**
     * @param  list<string>  $headers
     * @param  list<list<mixed>>  $rows
     */
    public function __construct(
        private readonly array $headers,
        private readonly array $rows,
    ) {}

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return array_map(
            static fn (string $h): string => (string) FormulaGuard::escape($h),
            $this->headers,
        );
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    public function array(): array
    {
        return array_map(
            static fn (array $row): array => FormulaGuard::escapeRow($row),
            $this->rows,
        );
    }

    public function bindValue(Cell $cell, mixed $value = null): bool
    {
        if ($value instanceof RichText) {
            return parent::bindValue($cell, $value);
        }

        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }
}
