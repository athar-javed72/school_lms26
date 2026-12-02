<?php

declare(strict_types=1);

namespace Modules\Platform\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Organization\Models\Organization;
use Modules\Platform\Enums\DomainType;
use Modules\Platform\Models\OrganizationDomain;

/**
 * @extends Factory<OrganizationDomain>
 */
final class OrganizationDomainFactory extends Factory
{
    protected $model = OrganizationDomain::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $rootDomain = (string) config('darsora.root_domain', 'darsora.test');
        $slug = 'school-'.Str::lower(Str::random(8));

        return [
            'organization_id' => Organization::factory(),
            'domain' => "{$slug}.{$rootDomain}",
            'type' => DomainType::PlatformSubdomain,
            'is_primary' => true,
            'verification_token' => null,
            'verified_at' => now(),
            'tls_status' => 'issued',
            'redirect_until' => null,
        ];
    }

    public function custom(bool $verified = true): self
    {
        return $this->state(fn (): array => [
            'domain' => 'portal.'.Str::lower(Str::random(8)).'.edu.pk',
            'type' => DomainType::Custom,
            'is_primary' => false,
            'verification_token' => Str::random(40),
            'verified_at' => $verified ? now() : null,
            'tls_status' => $verified ? 'issued' : 'pending',
        ]);
    }
}
