<?php

declare(strict_types=1);

namespace Modules\Organization\Services;

use Modules\Core\Contracts\Tenancy\ScopeCodeResolver;
use Modules\Core\Enums\NumberingScopeType;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Institution;
use Modules\Organization\Models\Organization;

final class OrganizationScopeCodeResolver implements ScopeCodeResolver
{
    public function resolve(int $organizationId, NumberingScopeType $scopeType, int $scopeId): array
    {
        $organization = Organization::query()->find($organizationId);
        $orgCode = $organization !== null ? strtoupper($organization->slug) : 'ORG';
        $fyStartMonth = $organization !== null ? $organization->fiscal_year_start_month : 7;
        $timezone = $organization !== null ? $organization->timezone : 'Asia/Karachi';

        $instCode = $orgCode;
        $branchCode = $orgCode;

        if ($scopeType === NumberingScopeType::Institution) {
            $institution = Institution::query()->find($scopeId);
            if ($institution !== null) {
                $instCode = $this->formatInstitutionCode($institution);
            }
        } elseif ($scopeType === NumberingScopeType::Branch) {
            $branch = Branch::query()->with('institution')->find($scopeId);
            if ($branch !== null) {
                $branchCode = strtoupper($branch->code);
                if ($branch->institution !== null) {
                    $instCode = $this->formatInstitutionCode($branch->institution);
                }
            }
        }

        return [
            'org' => $orgCode,
            'inst' => $instCode,
            'branch' => $branchCode,
            'fiscal_year_start_month' => $fyStartMonth,
            'timezone' => $timezone,
        ];
    }

    private function formatInstitutionCode(Institution $institution): string
    {
        $raw = $institution->short_name ?: $institution->name;
        $cleaned = preg_replace('/[^A-Za-z0-9]/', '', $raw) ?? '';

        return $cleaned !== '' ? strtoupper(substr($cleaned, 0, 12)) : 'INST';
    }
}
