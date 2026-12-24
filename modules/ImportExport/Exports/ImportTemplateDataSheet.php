<?php

declare(strict_types=1);

namespace Modules\ImportExport\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use Modules\Core\Contracts\ImportExport\ImportDefinition;
use Modules\ImportExport\Services\FormulaGuard;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\RichText\RichText;

final class ImportTemplateDataSheet extends DefaultValueBinder implements FromArray, WithCustomValueBinder, WithEvents, WithTitle
{
    public function __construct(
        private readonly ImportDefinition $definition,
        private readonly string $locale,
    ) {}

    public function title(): string
    {
        return 'Data';
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    public function array(): array
    {
        $headers = [];
        $keys = [];
        $sample = [];

        foreach ($this->definition->columns() as $column) {
            $headers[] = FormulaGuard::escape($column->label($this->locale));
            $keys[] = $column->key;
            $sample[] = FormulaGuard::escape($column->sample ?? '');
        }

        // Row 1: localized header; Row 2: hidden machine key row; Row 3: example row
        return [$headers, $keys, $sample];
    }

    /**
     * @return array<string, callable>
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();

                // Hide key row (row 2) so users only edit data starting at row 3.
                $sheet->getRowDimension(2)->setVisible(false);

                $sheet->getStyle('1:1')->getFont()->setBold(true);

                $columns = $this->definition->columns();
                foreach ($columns as $index => $column) {
                    $colLetter = Coordinate::stringFromColumnIndex($index + 1);
                    $sheet->getColumnDimension($colLetter)->setWidth(22);

                    if ($column->allowedValues !== []) {
                        $formulaList = '"'.implode(',', array_map(
                            static fn (string $value): string => str_replace('"', '""', $value),
                            $column->allowedValues,
                        )).'"';

                        $validation = $sheet->getCell("{$colLetter}3")->getDataValidation();
                        $validation->setType(DataValidation::TYPE_LIST);
                        $validation->setErrorStyle(DataValidation::STYLE_INFORMATION);
                        $validation->setAllowBlank(! $column->required);
                        $validation->setShowDropDown(true);
                        $validation->setShowInputMessage(true);
                        $validation->setShowErrorMessage(true);
                        $validation->setFormula1($formulaList);

                        $sheet->setDataValidation("{$colLetter}3:{$colLetter}500", clone $validation);
                    }
                }

                if ($this->locale === 'ur') {
                    $sheet->setRightToLeft(true);
                }
            },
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
