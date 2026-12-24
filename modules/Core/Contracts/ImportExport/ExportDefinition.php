<?php

declare(strict_types=1);

namespace Modules\Core\Contracts\ImportExport;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Data\ImportExport\ExportColumn;
use Modules\Core\Data\ImportExport\ExportContext;

interface ExportDefinition
{
    public function key(): string;

    public function permission(): string;

    public function labelKey(): string;

    /**
     * @return list<ExportColumn>
     */
    public function columns(): array;

    /**
     * @return list<string>
     */
    public function formats(): array;

    /**
     * @param  array<string, mixed>  $rawFilters
     * @return array<string, mixed>
     */
    public function normalizeFilters(array $rawFilters, ExportContext $context): array;

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<covariant Model>
     */
    public function query(array $filters, ExportContext $context): Builder;

    /**
     * Returns raw row values keyed by ExportColumn::$key (masking and formula protection run in BuildExport).
     *
     * @return array<string, string|int|float|bool|null>
     */
    public function mapRow(Model $record, ExportContext $context): array;
}
