<?php

declare(strict_types=1);

namespace Modules\ImportExport\Services;

use Modules\Core\Contracts\ImportExport\ImportDefinition;
use Modules\ImportExport\Models\ImportMapping;

final class ColumnMapper
{
    /**
     * Auto-map uploaded headers (and optional hidden key row) to definition column keys.
     *
     * @param  list<string>  $headers
     * @param  list<string>|null  $keyRow
     * @param  array<string, string|null>|null  $savedMapping
     * @return array<string, string|null> map of header label => target column key (or null to ignore)
     */
    public function autoMap(
        ImportDefinition $definition,
        array $headers,
        ?array $keyRow = null,
        ?array $savedMapping = null,
    ): array {
        $lookup = [];
        $validKeys = [];

        foreach ($definition->columns() as $column) {
            $validKeys[$column->key] = true;
            $lookup[$this->normalize($column->key)] = $column->key;
            $lookup[$this->normalize($column->labelEn)] = $column->key;
            $lookup[$this->normalize($column->labelUr)] = $column->key;

            foreach ($column->aliases as $alias) {
                $lookup[$this->normalize($alias)] = $column->key;
            }
        }

        $result = [];
        $usedKeys = [];

        foreach ($headers as $index => $header) {
            $headerLabel = trim($header);
            if ($headerLabel === '') {
                continue;
            }

            // 1. Saved mapping wins when the header matches and target key is valid.
            if ($savedMapping !== null && array_key_exists($headerLabel, $savedMapping)) {
                $target = $savedMapping[$headerLabel];
                if ($target === null || $target === '') {
                    $result[$headerLabel] = null;

                    continue;
                }

                if (isset($validKeys[$target])) {
                    $result[$headerLabel] = $target;
                    $usedKeys[$target] = true;

                    continue;
                }
            }

            // 2. Hidden key row match (from Darsora template).
            $keyCandidate = $keyRow[$index] ?? null;
            if (is_string($keyCandidate) && isset($validKeys[trim($keyCandidate)])) {
                $target = trim($keyCandidate);
                if (! isset($usedKeys[$target])) {
                    $result[$headerLabel] = $target;
                    $usedKeys[$target] = true;

                    continue;
                }
            }

            // 3. Exact normalized match on key, English label, Urdu label, or alias.
            $normalized = $this->normalize($headerLabel);
            $matched = $lookup[$normalized] ?? null;

            if ($matched !== null && ! isset($usedKeys[$matched])) {
                $result[$headerLabel] = $matched;
                $usedKeys[$matched] = true;
            } else {
                $result[$headerLabel] = null;
            }
        }

        return $result;
    }

    /**
     * @param  array<string, string|null>  $mapping
     * @return list<string>
     */
    public function missingRequiredColumns(ImportDefinition $definition, array $mapping): array
    {
        $mappedTargets = array_filter(array_values($mapping), static fn (?string $target): bool => $target !== null && $target !== '');
        $missing = [];

        foreach ($definition->columns() as $column) {
            if ($column->required && ! in_array($column->key, $mappedTargets, true)) {
                $missing[] = $column->key;
            }
        }

        return $missing;
    }

    /**
     * @param  array<string, string|null>  $mapping
     */
    public function saveMapping(string $importType, string $name, array $mapping, int $userId): ImportMapping
    {
        /** @var ImportMapping $saved */
        $saved = ImportMapping::query()->updateOrCreate(
            [
                'import_type' => $importType,
                'name' => trim($name),
            ],
            [
                'mapping' => $mapping,
                'created_by' => $userId,
                'updated_by' => $userId,
            ],
        );

        return $saved;
    }

    private function normalize(string $text): string
    {
        $trimmed = trim($text);
        $lower = mb_strtolower($trimmed);
        $collapsed = preg_replace('/[\s_\-]+/u', ' ', $lower) ?? $lower;

        return trim($collapsed);
    }
}
