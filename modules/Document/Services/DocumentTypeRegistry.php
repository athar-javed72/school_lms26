<?php

declare(strict_types=1);

namespace Modules\Document\Services;

use InvalidArgumentException;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Document\Contracts\DocumentDataProvider;
use Modules\Document\Contracts\DocumentType;

final class DocumentTypeRegistry
{
    /** @var array<string, DocumentType> */
    private array $types = [];

    public function register(DocumentType $type): void
    {
        $key = trim($type->key());
        if ($key === '' || preg_match('/^[a-z][a-z0-9_]*$/', $key) !== 1) {
            throw new InvalidArgumentException("Document type key [{$key}] must be snake_case.");
        }

        if (isset($this->types[$key])) {
            throw new InvalidArgumentException("Document type [{$key}] is already registered.");
        }

        $providerClass = $type->dataProviderClass();
        if (! is_subclass_of($providerClass, DocumentDataProvider::class)) {
            throw new InvalidArgumentException("Document type [{$key}] data provider [{$providerClass}] must implement DocumentDataProvider.");
        }

        if ($type->supportedLocaleModes() === []) {
            throw new InvalidArgumentException("Document type [{$key}] must support at least one locale mode.");
        }

        if ($type->issuable()) {
            $seqKey = $type->numberingSequenceKey();
            if (! is_string($seqKey) || trim($seqKey) === '') {
                throw new InvalidArgumentException("Issuable document type [{$key}] must declare a numberingSequenceKey.");
            }
        }

        $this->types[$key] = $type;
    }

    public function has(string $key): bool
    {
        return isset($this->types[$key]);
    }

    public function get(string $key): DocumentType
    {
        if (! isset($this->types[$key])) {
            throw new DomainRuleViolation(
                errorCode: 'document.unknown_type',
                translationKey: 'document::errors.unknown_type',
                context: ['type' => $key],
            );
        }

        return $this->types[$key];
    }

    /**
     * @return array<string, DocumentType>
     */
    public function all(): array
    {
        return $this->types;
    }

    /**
     * @return array<string, DocumentType>
     */
    public function issuable(): array
    {
        return array_filter($this->types, static fn (DocumentType $t): bool => $t->issuable());
    }

    /**
     * @return array<string, DocumentType>
     */
    public function forModule(string $moduleKey): array
    {
        return array_filter($this->types, static fn (DocumentType $t): bool => $t->module() === $moduleKey);
    }

    public function resolveProvider(DocumentType $type): DocumentDataProvider
    {
        $class = $type->dataProviderClass();
        /** @var DocumentDataProvider $provider */
        $provider = app()->make($class);

        return $provider;
    }
}
