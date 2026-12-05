<?php

declare(strict_types=1);

namespace Modules\Platform\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\OrganizationSettingsApplicator;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Contracts\TenantIdentitySetup;
use Modules\Identity\Models\User;
use Modules\Organization\Enums\OrganizationStatus;
use Modules\Organization\Models\Organization;
use Modules\Platform\Enums\DomainType;
use Modules\Platform\Enums\SubscriptionStatus;
use Modules\Platform\Events\OrganizationProvisioned;
use Modules\Platform\Models\OrganizationDomain;
use Modules\Platform\Models\OrganizationModule;
use Modules\Platform\Models\OrganizationSubscription;
use Modules\Platform\Models\Plan;
use Modules\Platform\Services\EntitlementService;
use Modules\Platform\Services\PlatformAuditor;
use Modules\Platform\Services\SlugRules;

final class ProvisionOrganization
{
    public function __construct(
        private readonly SlugRules $slugs,
        private readonly TenantIdentitySetup $identity,
        private readonly OrganizationSettingsApplicator $settings,
        private readonly EntitlementService $entitlements,
        private readonly PlatformAuditor $auditor,
    ) {}

    /**
     * @param  list<array{module_key: string, is_enabled: bool, ends_on?: string|null, reason?: string|null}>  $moduleOverrides
     */
    public function execute(
        int $actorId,
        string $legalName,
        string $displayName,
        ?string $displayNameUr,
        OrganizationStatus $status,
        string $timezone,
        string $currency,
        string $defaultLocale,
        int $fiscalYearStartMonth,
        ?string $address,
        ?string $city,
        ?string $phone,
        ?string $email,
        ?string $ntn,
        string $ownerName,
        ?string $ownerNameUr,
        ?string $ownerEmail,
        ?string $ownerMobile,
        string $ownerLocale,
        string $slug,
        int $planId,
        array $moduleOverrides = [],
    ): Organization {
        if (! in_array($status, [OrganizationStatus::Trial, OrganizationStatus::Active], true)) {
            throw new DomainRuleViolation(
                errorCode: 'platform.provision_status_invalid',
                translationKey: 'platform::errors.provision_status_invalid',
            );
        }

        $slug = $this->slugs->normalize($slug);
        $slugError = $this->slugs->error($slug);
        if ($slugError !== null) {
            throw new DomainRuleViolation(
                errorCode: $slugError,
                translationKey: 'platform::errors.'.$this->errorKey($slugError),
            );
        }

        $ownerEmail = is_string($ownerEmail) ? mb_strtolower(trim($ownerEmail)) : null;
        $ownerMobile = is_string($ownerMobile) ? trim($ownerMobile) : null;
        if (($ownerEmail === null || $ownerEmail === '') && ($ownerMobile === null || $ownerMobile === '')) {
            throw new DomainRuleViolation(
                errorCode: 'platform.owner_contact_required',
                translationKey: 'platform::errors.owner_contact_required',
            );
        }

        $plan = Plan::query()->whereKey($planId)->where('is_active', true)->first();
        if (! $plan instanceof Plan) {
            throw new DomainRuleViolation(
                errorCode: 'platform.plan_not_found',
                translationKey: 'platform::errors.plan_not_found',
            );
        }

        $organization = DB::transaction(function () use (
            $actorId,
            $legalName,
            $displayName,
            $displayNameUr,
            $status,
            $timezone,
            $currency,
            $defaultLocale,
            $fiscalYearStartMonth,
            $address,
            $city,
            $phone,
            $email,
            $ntn,
            $ownerName,
            $ownerNameUr,
            $ownerEmail,
            $ownerMobile,
            $ownerLocale,
            $slug,
            $plan,
            $moduleOverrides,
        ): Organization {
            $organization = Organization::query()->create([
                'slug' => $slug,
                'legal_name' => $legalName,
                'display_name' => $displayName,
                'display_name_ur' => $displayNameUr,
                'status' => $status,
                'timezone' => $timezone,
                'currency' => $currency,
                'default_locale' => $defaultLocale,
                'fiscal_year_start_month' => $fiscalYearStartMonth,
                'ntn' => $ntn,
                'address' => $address,
                'city' => $city,
                'phone' => $phone,
                'email' => $email,
                'trial_ends_at' => $status === OrganizationStatus::Trial ? CarbonImmutable::now()->addDays(14) : null,
            ]);

            OrganizationDomain::query()->create([
                'organization_id' => $organization->id,
                'domain' => $this->slugs->domainFor($slug),
                'type' => DomainType::PlatformSubdomain,
                'is_primary' => true,
                'verified_at' => CarbonImmutable::now(),
            ]);

            $subscriptionStatus = $status === OrganizationStatus::Trial
                ? SubscriptionStatus::Trial
                : SubscriptionStatus::Active;

            OrganizationSubscription::query()->create([
                'organization_id' => $organization->id,
                'plan_id' => $plan->id,
                'status' => $subscriptionStatus,
                'starts_on' => CarbonImmutable::today()->toDateString(),
                'ends_on' => null,
            ]);

            foreach ($moduleOverrides as $override) {
                OrganizationModule::query()->create([
                    'organization_id' => $organization->id,
                    'module_key' => $override['module_key'],
                    'is_enabled' => $override['is_enabled'],
                    'starts_on' => CarbonImmutable::today()->toDateString(),
                    'ends_on' => $override['ends_on'] ?? null,
                    'reason' => $override['reason'] ?? 'Provisioned override',
                    'granted_by' => $actorId,
                ]);
            }

            $snapshot = Tenancy::current()->snapshot();

            try {
                Tenancy::actAs($organization);
                $this->identity->seedRoleTemplates((int) $organization->id);
                $this->settings->applyDefaults((int) $organization->id);
                $owner = $this->identity->createOwner(
                    organizationId: (int) $organization->id,
                    name: $ownerName,
                    nameUr: $ownerNameUr,
                    email: $ownerEmail,
                    mobile: $ownerMobile,
                    locale: $ownerLocale,
                );
            } finally {
                Tenancy::current()->restore($snapshot);
            }

            $organization->setRelation('owner', $owner);

            return $organization;
        });

        /** @var User $owner */
        $owner = $organization->getRelation('owner');
        $this->identity->sendOwnerActivation($owner);

        $this->entitlements->forget((int) $organization->id);

        $this->auditor->record(
            action: 'platform.organization.provisioned',
            auditableType: 'organization',
            auditableId: (int) $organization->id,
            auditableUuid: $organization->uuid,
            oldValues: null,
            newValues: [
                'slug' => $organization->slug,
                'status' => $organization->status->value,
                'plan_id' => $planId,
                'owner_user_id' => $owner->id,
            ],
            reason: null,
        );

        event(new OrganizationProvisioned(
            organizationId: (int) $organization->id,
            organizationUuid: $organization->uuid,
            ownerUserId: (int) $owner->id,
        ));

        return $organization;
    }

    private function errorKey(string $code): string
    {
        return match ($code) {
            'platform.slug_reserved' => 'slug_reserved',
            'platform.slug_taken' => 'slug_taken',
            default => 'slug_invalid',
        };
    }
}
