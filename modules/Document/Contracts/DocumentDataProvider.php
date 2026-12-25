<?php

declare(strict_types=1);

namespace Modules\Document\Contracts;

use Modules\Document\Data\DocumentData;

interface DocumentDataProvider
{
    /**
     * Build document payload data for the given subject.
     *
     * @param  array<string, mixed>  $options
     */
    public function provide(mixed $subject, array $options = []): DocumentData;

    /**
     * Build representative sample payload data for template previews.
     */
    public function sample(): DocumentData;
}
