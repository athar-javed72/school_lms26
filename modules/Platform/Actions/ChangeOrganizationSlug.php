<?php

declare(strict_types=1);

namespace Modules\Platform\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Organization\Models\Organization;
use Modules\Platform\Enums\DomainType;
use Modules\Platform\Models\OrganizationDomain;
use Modules\Platform\Services\PlatformAuditor;
use Modules\Platform\Services\SlugRules;

final class ChangeOrganizationSlug
{
    public function __construct(
        private readonly SlugRules $slugs,
        private readonly PlatformAuditor $auditor,
    ) {}

    public function execute(Organization $organization, string $slug, string $reason): Organization
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 10) {
            throw new DomainRuleViolation(
                errorCode: 'platform.reason_required',
                translationKey: 'platform::errors.reason_required',
            );
        }

        $slug = $this->slugs->normalize($slug);
        $slugError = $this->slugs->error($slug, (int) $organization->id);
        if ($slugError !== null) {
            throw new DomainRuleViolation(
                errorCode: $slugError,
                translationKey: 'platform::errors.slug_invalid',
            );
        }

        if ($slug === $organization->slug) {
            return $organization;
        }

        $previous = $organization->slug;

        DB::transaction(function () use ($organization, $slug): void {
            $current = OrganizationDomain::query()
                ->where('organization_id', $organization->id)
                ->where('is_primary', true)
                ->first();

            if ($current instanceof OrganizationDomain) {
                $current->forceFill([
                    'is_primary' => false,
                    'redirect_until' => CarbonImmutable::now()->addDays(90),
                ])->save();
            }

            OrganizationDomain::query()->create([
                'organization_id' => $organization->id,
                'domain' => $this->slugs->domainFor($slug),
                'type' => DomainType::PlatformSubdomain,
                'is_primary' => true,
                'verified_at' => CarbonImmutable::now(),
            ]);

            $organization->forceFill(['slug' => $slug])->save();
        });

        $this->auditor->record(
            action: 'platform.organization.slug_changed',
            auditableType: 'organization',
            auditableId: (int) $organization->id,
            auditableUuid: $organization->uuid,
            oldValues: ['slug' => $previous],
            newValues: ['slug' => $slug],
            reason: $reason,
        );

        return $organization->refresh();
    }
}
