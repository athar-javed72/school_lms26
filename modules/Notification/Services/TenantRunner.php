<?php

declare(strict_types=1);

namespace Modules\Notification\Services;

use Modules\Core\Tenancy\Tenancy;
use Modules\Organization\Models\Organization;

/**
 * Runs engine work inside the tenant context of the organization that owns the event,
 * restoring the caller's context afterwards (platform-host flows such as provisioning).
 */
final class TenantRunner
{
    /** @var array<int, Organization|null> */
    private array $organizations = [];

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function run(int $organizationId, callable $callback): mixed
    {
        $context = Tenancy::current();
        if ($context->organizationId === $organizationId && ! $context->isBypassed()) {
            return $callback();
        }

        $previous = $context->snapshot();

        try {
            Tenancy::actAs($this->organization($organizationId) ?? $organizationId);

            return $callback();
        } finally {
            $context->restore($previous);
            Tenancy::syncLaravelContext($context);
        }
    }

    public function organization(int $organizationId): ?Organization
    {
        if (! array_key_exists($organizationId, $this->organizations)) {
            $organization = Organization::query()->find($organizationId);
            $this->organizations[$organizationId] = $organization instanceof Organization ? $organization : null;
        }

        return $this->organizations[$organizationId];
    }

    public function timezone(int $organizationId): string
    {
        $context = Tenancy::current();
        if ($context->organizationId === $organizationId && is_string($context->timezone) && $context->timezone !== '') {
            return $context->timezone;
        }

        $timezone = $this->organization($organizationId)?->timezone;

        return is_string($timezone) && $timezone !== '' ? $timezone : (string) config('app.timezone', 'UTC');
    }

    public function defaultLocale(int $organizationId): string
    {
        $locale = $this->organization($organizationId)?->default_locale;

        return is_string($locale) && $locale !== '' ? $locale : 'en';
    }

    public function forget(): void
    {
        $this->organizations = [];
    }
}
