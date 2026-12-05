<?php

declare(strict_types=1);

namespace Modules\Platform\Queries;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Modules\Core\Tenancy\TenantContext;
use Modules\Platform\Enums\AnnouncementAudience;
use Modules\Platform\Models\PlatformAnnouncement;
use Modules\Platform\Services\LimitEnforcer;

final class ActiveAnnouncementQuery
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly LimitEnforcer $limits,
    ) {}

    /**
     * @return Collection<int, PlatformAnnouncement>
     */
    public function forCurrentOrganization(): Collection
    {
        if (! $this->context->hasOrganization()) {
            return collect();
        }

        $plan = $this->limits->activePlan($this->context->requireOrganization());
        $planId = $plan?->id;
        $now = CarbonImmutable::now();

        return PlatformAnnouncement::query()
            ->whereNotNull('published_at')
            ->where('published_at', '<=', $now)
            ->where(static function ($query) use ($now): void {
                $query->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(static function ($query) use ($now): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>=', $now);
            })
            ->where(static function ($query) use ($planId): void {
                $query->where('audience', AnnouncementAudience::All->value);
                if ($planId !== null) {
                    $query->orWhere(static function ($inner) use ($planId): void {
                        $inner->where('audience', AnnouncementAudience::Plan->value)
                            ->where('plan_id', $planId);
                    });
                }
            })
            ->orderByDesc('published_at')
            ->limit(3)
            ->get();
    }
}
