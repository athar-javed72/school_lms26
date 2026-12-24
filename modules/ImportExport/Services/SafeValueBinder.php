<?php

declare(strict_types=1);

namespace Modules\ImportExport\Services;

use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\RichText\RichText;

/**
 * Prevents PhpSpreadsheet 5 from turning escaped or leading-zero values into formulas or numbers.
 */
final class SafeValueBinder extends DefaultValueBinder
{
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
