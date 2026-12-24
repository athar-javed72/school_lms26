<?php

declare(strict_types=1);

namespace Modules\ImportExport\Services;

use Generator;
use Modules\Core\Contracts\ImportExport\ImportDefinition;
use Modules\Core\Exceptions\DomainRuleViolation;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Reads XLSX and CSV spreadsheets without ever evaluating formulas.
 */
final class SpreadsheetReader
{
    public function __construct(
        private readonly SpreadsheetSecurityGuard $securityGuard,
    ) {}

    /**
     * @return array{
     *     headers: list<string>,
     *     key_row: list<string>|null,
     *     samples: list<list<string>>,
     *     total_rows: int
     * }
     */
    public function inspect(string $path, string $extension, ImportDefinition $definition, int $sampleRows = 3): array
    {
        $this->securityGuard->assertSafe($path, $extension);

        $headers = [];
        $keyRow = null;
        $samples = [];
        $totalRows = 0;

        $validKeys = [];
        foreach ($definition->columns() as $col) {
            $validKeys[$col->key] = true;
        }

        $firstRowSeen = false;
        $secondRowChecked = false;

        foreach ($this->rawRows($path, $extension) as $rawRow) {
            if (! $firstRowSeen) {
                $firstRowSeen = true;
                $headers = array_map(
                    static fn (mixed $v): string => trim((string) ($v ?? '')),
                    $rawRow['values'],
                );

                continue;
            }

            if (! $secondRowChecked) {
                $secondRowChecked = true;
                if ($this->looksLikeKeyRow($rawRow['values'], $validKeys)) {
                    $keyRow = array_map(
                        static fn (mixed $v): string => trim((string) ($v ?? '')),
                        $rawRow['values'],
                    );

                    continue;
                }
            }

            if ($this->isEmptyRow($rawRow['values'])) {
                continue;
            }

            $totalRows++;
            if (count($samples) < $sampleRows) {
                $samples[] = array_map(
                    static fn (mixed $v): string => trim((string) ($v ?? '')),
                    $rawRow['values'],
                );
            }
        }

        return [
            'headers' => $headers,
            'key_row' => $keyRow,
            'samples' => $samples,
            'total_rows' => $totalRows,
        ];
    }

    /**
     * Yields non-empty data rows after the header (and optional hidden key row).
     *
     * @return Generator<int, array{row_number: int, values: list<string|null>, formula_indices: list<int>}>
     */
    public function dataRows(string $path, string $extension, ImportDefinition $definition): Generator
    {
        $this->securityGuard->assertSafe($path, $extension);

        $validKeys = [];
        foreach ($definition->columns() as $col) {
            $validKeys[$col->key] = true;
        }

        $firstRowSeen = false;
        $secondRowChecked = false;
        $maxRows = (int) config('import_export.max_rows', 20000);
        $count = 0;

        foreach ($this->rawRows($path, $extension) as $rawRow) {
            if (! $firstRowSeen) {
                $firstRowSeen = true;

                continue;
            }

            if (! $secondRowChecked) {
                $secondRowChecked = true;
                if ($this->looksLikeKeyRow($rawRow['values'], $validKeys)) {
                    continue;
                }
            }

            if ($this->isEmptyRow($rawRow['values'])) {
                continue;
            }

            $count++;
            if ($count > $maxRows) {
                throw new DomainRuleViolation(
                    errorCode: 'import_export.row_limit_exceeded',
                    translationKey: 'import_export::errors.row_limit_exceeded',
                    context: ['max_rows' => $maxRows],
                );
            }

            yield $rawRow;
        }
    }

    /**
     * @return Generator<int, array{row_number: int, values: list<string|null>, formula_indices: list<int>}>
     */
    public function rawRows(string $path, string $extension): Generator
    {
        $ext = strtolower($extension);

        if ($ext === 'csv') {
            yield from $this->readCsv($path);

            return;
        }

        if ($ext === 'xlsx') {
            yield from $this->readXlsx($path);

            return;
        }

        throw new DomainRuleViolation(
            errorCode: 'core.invalid_file_type',
            translationKey: 'core::errors.invalid_file_type',
        );
    }

    /**
     * @return Generator<int, array{row_number: int, values: list<string|null>, formula_indices: list<int>}>
     */
    private function readCsv(string $path): Generator
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new DomainRuleViolation(
                errorCode: 'import_export.invalid_spreadsheet',
                translationKey: 'import_export::errors.invalid_spreadsheet',
            );
        }

        try {
            $rowNumber = 0;
            while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                $rowNumber++;
                $values = [];
                $formulaIndices = [];

                foreach ($row as $idx => $cell) {
                    if ($idx === 0 && is_string($cell)) {
                        $cell = preg_replace('/^\xEF\xBB\xBF/', '', $cell) ?? $cell;
                    }

                    $str = $cell === null ? null : trim($cell);
                    if ($str === '') {
                        $str = null;
                    }

                    if ($str !== null && str_starts_with(ltrim($str), '=')) {
                        $formulaIndices[] = $idx;
                    }

                    $values[] = $str;
                }

                yield [
                    'row_number' => $rowNumber,
                    'values' => $values,
                    'formula_indices' => $formulaIndices,
                ];
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return Generator<int, array{row_number: int, values: list<string|null>, formula_indices: list<int>}>
     */
    private function readXlsx(string $path): Generator
    {
        $reader = IOFactory::createReader('Xlsx');
        $reader->setReadDataOnly(true);
        $reader->setReadEmptyCells(false);

        $spreadsheet = $reader->load($path);

        try {
            /** @var Worksheet $sheet */
            $sheet = $spreadsheet->getSheet(0);
            $highestColumn = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());

            foreach ($sheet->getRowIterator() as $row) {
                $rowNumber = $row->getRowIndex();
                $values = array_fill(0, $highestColumn, null);
                $formulaIndices = [];

                $cellIterator = $row->getCellIterator();
                $cellIterator->setIterateOnlyExistingCells(true);

                /** @var Cell $cell */
                foreach ($cellIterator as $cell) {
                    $colIndex = Coordinate::columnIndexFromString($cell->getColumn()) - 1;
                    $raw = $cell->getValue();

                    if ($cell->isFormula() || (is_string($raw) && str_starts_with(ltrim($raw), '='))) {
                        $formulaIndices[] = $colIndex;
                        $values[$colIndex] = is_scalar($raw) ? (string) $raw : '=FORMULA';

                        continue;
                    }

                    if ($raw === null) {
                        $values[$colIndex] = null;

                        continue;
                    }

                    if (is_numeric($raw) && ExcelDate::isDateTime($cell)) {
                        $dt = ExcelDate::excelToDateTimeObject((float) $raw);
                        $values[$colIndex] = $dt->format('Y-m-d');

                        continue;
                    }

                    if (is_bool($raw)) {
                        $values[$colIndex] = $raw ? '1' : '0';

                        continue;
                    }

                    $str = trim((string) $raw);
                    $values[$colIndex] = $str === '' ? null : $str;
                }

                yield [
                    'row_number' => $rowNumber,
                    'values' => $values,
                    'formula_indices' => $formulaIndices,
                ];
            }
        } finally {
            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);
        }
    }

    /**
     * @param  list<string|null>  $values
     * @param  array<string, true>  $validKeys
     */
    private function looksLikeKeyRow(array $values, array $validKeys): bool
    {
        $nonEmpty = 0;

        foreach ($values as $value) {
            if ($value === null || trim($value) === '') {
                continue;
            }

            $key = trim($value);
            if (! isset($validKeys[$key])) {
                return false;
            }

            $nonEmpty++;
        }

        return $nonEmpty >= 2;
    }

    /**
     * @param  list<string|null>  $values
     */
    private function isEmptyRow(array $values): bool
    {
        foreach ($values as $value) {
            if ($value !== null && trim($value) !== '') {
                return false;
            }
        }

        return true;
    }
}
