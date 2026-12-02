<?php

declare(strict_types=1);

namespace Modules\Core\Contracts\Tenancy;

final readonly class ResolvedTenant
{
    public function __construct(
        public int $organizationId,
        public string $organizationUuid,
        public string $slug,
        public string $status,
        public string $timezone,
        public string $locale,
        public ?string $redirectToDomain = null,
        public ?string $redirectUntil = null,
    ) {}

    public function isSuspended(): bool
    {
        return $this->status === 'suspended';
    }

    public function isArchived(): bool
    {
        return $this->status === 'archived';
    }

    public function isRedirect(): bool
    {
        return $this->redirectToDomain !== null;
    }
}
