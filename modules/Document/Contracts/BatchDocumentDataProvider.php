<?php

declare(strict_types=1);

namespace Modules\Document\Contracts;

use Modules\Document\Data\DocumentData;

/**
 * Optional extension for document data providers that support batch eager-loading
 * so RenderDocumentChunk fetches a chunk's subjects in one query instead of N queries.
 */
interface BatchDocumentDataProvider extends DocumentDataProvider
{
    /**
     * Load document payloads for all subjects in a chunk.
     *
     * @param  list<mixed>  $subjects
     * @param  array<string, mixed>  $options
     * @return array<int, DocumentData> Keyed by original index in $subjects
     */
    public function provideMany(array $subjects, array $options = []): array;
}
