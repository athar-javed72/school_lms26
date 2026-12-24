<?php

declare(strict_types=1);

namespace Modules\Core\Contracts\ImportExport;

use Modules\Core\Data\ImportExport\CreatedRecordRef;
use Modules\Core\Data\ImportExport\DuplicateMatch;
use Modules\Core\Data\ImportExport\ImportColumn;
use Modules\Core\Data\ImportExport\ImportContext;
use Modules\Core\Data\ImportExport\RowResult;

interface ImportDefinition
{
    public function key(): string;

    public function permission(): string;

    public function labelKey(): string;

    public function descriptionKey(): ?string;

    /**
     * @return list<ImportColumn>
     */
    public function columns(): array;

    /**
     * Groups of column keys that identify duplicates inside the file and in the database.
     *
     * @return list<list<string>>
     */
    public function uniquenessKeys(): array;

    public function supportsUpdateMode(): bool;

    /**
     * @param  array<string, mixed>  $row
     */
    public function validateRow(array $row, ImportContext $context): RowResult;

    /**
     * @param  array<string, mixed>  $row
     */
    public function findDuplicate(array $row, ImportContext $context): ?DuplicateMatch;

    /**
     * @param  array<string, mixed>  $row
     */
    public function commitRow(array $row, ImportContext $context): CreatedRecordRef;

    /**
     * Optional hook invoked after commitRow() completes for side effects such as invitations.
     *
     * @param  array<string, mixed>  $row
     */
    public function afterCommitRow(CreatedRecordRef $record, array $row, ImportContext $context): void;
}
