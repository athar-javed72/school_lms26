<?php

declare(strict_types=1);

namespace Modules\Settings\Services;

use Modules\Core\Contracts\SettingReader;
use Modules\Core\Tenancy\TenantContext;
use Modules\Settings\Support\SettingRegistry;

final class ConfiguredSettingReader implements SettingReader
{
    public function __construct(
        private readonly SettingResolver $resolver,
    ) {}

    public function get(string $key, mixed $default = null): mixed
    {
        if (! app(TenantContext::class)->hasOrganization()) {
            return $default;
        }

        if (! app(SettingRegistry::class)->has($key)) {
            return $default;
        }

        return $this->resolver->get($key, $default);
    }

    public function getForInstitution(string $key, int $institutionId, mixed $default = null): mixed
    {
        if (! app(TenantContext::class)->hasOrganization()) {
            return $default;
        }

        if (! app(SettingRegistry::class)->has($key)) {
            return $default;
        }

        return $this->resolver->resolve($key, null, $institutionId)->value;
    }
}
