<?php

declare(strict_types=1);

namespace Modules\ImportExport\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use Modules\Core\Contracts\ImportExport\ImportDefinition;
use Modules\ImportExport\Services\FormulaGuard;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\RichText\RichText;

final class ImportTemplateInstructionsSheet extends DefaultValueBinder implements FromArray, WithCustomValueBinder, WithEvents, WithHeadings, WithTitle
{
    public function __construct(
        private readonly ImportDefinition $definition,
    ) {}

    public function title(): string
    {
        return 'Instructions';
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return [
            'Column key',
            'Label (English)',
            'Label (Urdu)',
            'Required',
            'Type',
            'Allowed values',
            'Example',
            'Notes (English)',
            'Notes (Urdu)',
        ];
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    public function array(): array
    {
        $rows = [];

        foreach ($this->definition->columns() as $column) {
            $rows[] = FormulaGuard::escapeRow([
                $column->key,
                $column->labelEn,
                $column->labelUr,
                $column->required ? 'Yes / ہاں' : 'No / نہیں',
                $column->type,
                implode(', ', $column->allowedValues),
                $column->sample ?? '',
                $column->helpEn ?? '',
                $column->helpUr ?? '',
            ]);
        }

        $rows[] = ['', '', '', '', '', '', '', '', ''];
        $rows[] = FormulaGuard::escapeRow([
            'notes',
            'Do not remove or edit row 2 (hidden key row). Do not include formulas or macros. Delete the sample row before uploading.',
            'دوسری قطار (چھپی ہوئی کلیدی قطار) کو حذف یا تبدیل نہ کریں۔ فارمولے یا میکروز شامل نہ کریں۔ اپ لوڈ سے پہلے مثالی قطار حذف کر دیں۔',
            '',
            '',
            '',
            '',
            '',
            '',
        ]);

        return $rows;
    }

    /**
     * @return array<string, callable>
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => static function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $sheet->getStyle('1:1')->getFont()->setBold(true);

                for ($col = 1; $col <= 9; $col++) {
                    $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($col))->setWidth(24);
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
