<?php

declare(strict_types=1);

namespace Modules\ImportExport\Services;

use Modules\Core\Contracts\ImportExport\ImportDefinition;
use Modules\Core\Data\ImportExport\DuplicateMatch;
use Modules\Core\Data\ImportExport\ImportContext;

final class DuplicateDetector
{
    /** @var array<string, array<string, int>> */
    private array $seenKeys = [];

    public function reset(): void
    {
        $this->seenKeys = [];
    }

    /**
     * Checks in-file duplicates first (O(1) hash lookup), then database duplicates via the definition.
     *
     * @param  array<string, mixed>  $normalizedRow
     */
    public function detect(
        ImportDefinition $definition,
        array $normalizedRow,
        int $rowNumber,
        ImportContext $context,
    ): ?DuplicateMatch {
        $columnLabels = [];
        foreach ($definition->columns() as $col) {
            $columnLabels[$col->key] = $col->label($context->locale);
        }

        foreach ($definition->uniquenessKeys() as $keyGroup) {
            $composite = $this->buildCompositeKey($keyGroup, $normalizedRow);
            if ($composite === null) {
                continue;
            }

            $groupName = implode('+', $keyGroup);

            if (isset($this->seenKeys[$groupName][$composite])) {
                $firstRow = $this->seenKeys[$groupName][$composite];
                $fieldLabel = implode(' + ', array_map(
                    static fn (string $key): string => $columnLabels[$key] ?? $key,
                    $keyGroup,
                ));

                return new DuplicateMatch(
                    scope: 'in_file',
                    key: $groupName,
                    value: $composite,
                    message: __('import_export::errors.duplicate_in_file', [
                        'field' => $fieldLabel,
                        'row' => $firstRow,
                    ], $context->locale),
                );
            }

            $this->seenKeys[$groupName][$composite] = $rowNumber;
        }

        return $definition->findDuplicate($normalizedRow, $context);
    }

    /**
     * @param  list<string>  $keyGroup
     * @param  array<string, mixed>  $row
     */
    private function buildCompositeKey(array $keyGroup, array $row): ?string
    {
        $parts = [];

        foreach ($keyGroup as $field) {
            $value = $row[$field] ?? null;
            if (! is_scalar($value)) {
                return null;
            }

            $trimmed = mb_strtolower(trim((string) $value));
            if ($trimmed === '') {
                return null;
            }

            $parts[] = $trimmed;
        }

        return implode('|', $parts);
    }
}
