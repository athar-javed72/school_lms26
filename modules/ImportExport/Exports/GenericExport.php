<?php

declare(strict_types=1);

namespace Modules\ImportExport\Exports;

use Generator;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithCustomCsvSettings;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Modules\ImportExport\Services\FormulaGuard;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\RichText\RichText;

final class GenericExport extends DefaultValueBinder implements FromGenerator, WithCustomCsvSettings, WithCustomValueBinder, WithHeadings, WithStrictNullComparison
{
    /**
     * @param  list<string>  $headings
     * @param  iterable<int, list<mixed>>  $rows
     */
    public function __construct(
        private readonly array $headings,
        private readonly iterable $rows,
    ) {}

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return array_map(
            static fn (string $heading): string => (string) FormulaGuard::escape($heading),
            $this->headings,
        );
    }

    public function generator(): Generator
    {
        foreach ($this->rows as $row) {
            yield FormulaGuard::escapeRow($row);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function getCsvSettings(): array
    {
        return [
            'delimiter' => ',',
            'enclosure' => '"',
            'line_ending' => "\r\n",
            'use_bom' => true,
            'excel_compatibility' => false,
        ];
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
