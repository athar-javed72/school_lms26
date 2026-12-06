<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\Tenancy\ScopeCodeResolver;
use Modules\Core\Data\NumberingFormat;
use Modules\Core\Data\ScopeRef;
use Modules\Core\Enums\NumberingResetPolicy;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Models\NumberingSequence;
use Modules\Core\Support\Registries\NumberingFormatRegistry;
use Modules\Core\Tenancy\Tenancy;

final class NumberingService
{
    public function __construct(
        private readonly NumberingFormatRegistry $registry,
        private readonly ?ScopeCodeResolver $scopeCodeResolver = null,
    ) {}

    public function next(
        string $sequenceKey,
        ScopeRef $scope,
        ?string $periodKey = null,
        ?DateTimeInterface $date = null,
    ): string {
        $definition = $this->registry->get($sequenceKey);

        return $this->allocateNext($sequenceKey, $definition, $scope, $periodKey, $date);
    }

    public function nextGapless(
        string $sequenceKey,
        ScopeRef $scope,
        ?string $periodKey = null,
        ?DateTimeInterface $date = null,
    ): string {
        $definition = $this->registry->get($sequenceKey);

        if (! $definition->isGapless) {
            throw new DomainRuleViolation(
                errorCode: 'core.numbering_sequence_not_gapless',
                translationKey: 'core::errors.numbering_sequence_not_gapless',
                context: ['key' => $sequenceKey],
            );
        }

        return $this->allocateNext($sequenceKey, $definition, $scope, $periodKey, $date);
    }

    private function allocateNext(
        string $sequenceKey,
        NumberingFormat $definition,
        ScopeRef $scope,
        ?string $periodKey,
        ?DateTimeInterface $date,
    ): string {
        if (DB::connection()->transactionLevel() < 1) {
            throw new DomainRuleViolation(
                errorCode: 'core.transaction_required',
                translationKey: 'core::errors.transaction_required',
            );
        }

        $context = Tenancy::current();
        $organizationId = $context->requireOrganization();

        $codes = $this->resolveCodes($organizationId, $scope);
        $timezone = $codes['timezone'];
        $fyStartMonth = $codes['fiscal_year_start_month'];

        $targetDate = $date !== null
            ? CarbonImmutable::instance($date)->setTimezone($timezone)
            : CarbonImmutable::now($timezone);

        $resolvedPeriodKey = $periodKey ?? $this->resolvePeriodKey($definition->resetPolicy, $targetDate, $fyStartMonth);

        // Serialize allocators for the same sequence across connections so concurrent
        // insertOrIgnore + SELECT FOR UPDATE races cannot deadlock (MySQL 1213).
        $advisoryLock = $this->advisoryLockName(
            $organizationId,
            $sequenceKey,
            $scope,
            $resolvedPeriodKey,
        );
        $this->acquireAdvisoryLock($advisoryLock);

        try {
            $sequence = $this->lockOrCreateSequence(
                organizationId: $organizationId,
                sequenceKey: $sequenceKey,
                scope: $scope,
                periodKey: $resolvedPeriodKey,
                definition: $definition,
                userId: $context->userId,
            );

            $currentValue = $sequence->next_value;
            $sequence->next_value = $currentValue + 1;
            $sequence->updated_by = $context->userId;
            $sequence->save();

            return $this->formatNumber(
                format: $sequence->format,
                defaultPadding: $sequence->padding,
                value: $currentValue,
                date: $targetDate,
                fyStartMonth: $fyStartMonth,
                codes: $codes,
            );
        } finally {
            $this->releaseAdvisoryLock($advisoryLock);
        }
    }

    private function lockOrCreateSequence(
        int $organizationId,
        string $sequenceKey,
        ScopeRef $scope,
        string $periodKey,
        NumberingFormat $definition,
        ?int $userId,
    ): NumberingSequence {
        $criteria = [
            'organization_id' => $organizationId,
            'sequence_key' => $sequenceKey,
            'scope_type' => $scope->type->value,
            'scope_id' => $scope->id,
            'period_key' => $periodKey,
        ];

        /** @var NumberingSequence|null $locked */
        $locked = NumberingSequence::query()
            ->where($criteria)
            ->lockForUpdate()
            ->first();

        if ($locked !== null) {
            return $locked;
        }

        $now = now();
        NumberingSequence::query()->insertOrIgnore([
            'organization_id' => $organizationId,
            'sequence_key' => $sequenceKey,
            'scope_type' => $scope->type->value,
            'scope_id' => $scope->id,
            'period_key' => $periodKey,
            'format' => $definition->format,
            'next_value' => 1,
            'padding' => $definition->padding,
            'is_gapless' => $definition->isGapless,
            'reset_policy' => $definition->resetPolicy->value,
            'created_by' => $userId,
            'updated_by' => $userId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        /** @var NumberingSequence $created */
        $created = NumberingSequence::query()
            ->where($criteria)
            ->lockForUpdate()
            ->firstOrFail();

        return $created;
    }

    private function advisoryLockName(
        int $organizationId,
        string $sequenceKey,
        ScopeRef $scope,
        string $periodKey,
    ): string {
        // MySQL GET_LOCK names are capped at 64 characters.
        $raw = implode(':', [
            'nsq',
            (string) $organizationId,
            $sequenceKey,
            $scope->type->value,
            (string) $scope->id,
            $periodKey,
        ]);

        return strlen($raw) <= 64 ? $raw : 'nsq:'.hash('sha256', $raw);
    }

    private function acquireAdvisoryLock(string $name): void
    {
        $row = DB::selectOne('select get_lock(?, 10) as acquired', [$name]);
        $acquired = (int) ($row->acquired ?? 0);

        if ($acquired !== 1) {
            throw new DomainRuleViolation(
                errorCode: 'core.numbering_lock_timeout',
                translationKey: 'core::errors.numbering_lock_timeout',
                context: ['lock' => $name],
            );
        }
    }

    private function releaseAdvisoryLock(string $name): void
    {
        DB::selectOne('select release_lock(?) as released', [$name]);
    }

    /**
     * @return array{org: string, inst: string, branch: string, fiscal_year_start_month: int, timezone: string}
     */
    private function resolveCodes(int $organizationId, ScopeRef $scope): array
    {
        $resolved = $this->scopeCodeResolver !== null
            ? $this->scopeCodeResolver->resolve($organizationId, $scope->type, $scope->id)
            : [
                'org' => 'ORG',
                'inst' => 'INST',
                'branch' => (string) $scope->id,
                'fiscal_year_start_month' => 7,
                'timezone' => Tenancy::current()->timezone ?? 'Asia/Karachi',
            ];

        if ($scope->organizationCode !== null) {
            $resolved['org'] = strtoupper($scope->organizationCode);
        }

        if ($scope->institutionCode !== null) {
            $resolved['inst'] = strtoupper($scope->institutionCode);
        }

        if ($scope->branchCode !== null) {
            $resolved['branch'] = strtoupper($scope->branchCode);
        }

        return $resolved;
    }

    private function resolvePeriodKey(
        NumberingResetPolicy $policy,
        CarbonImmutable $date,
        int $fyStartMonth,
    ): string {
        return match ($policy) {
            NumberingResetPolicy::Never => '',
            NumberingResetPolicy::Yearly => $date->format('Y'),
            NumberingResetPolicy::Monthly => $date->format('Y-m'),
            NumberingResetPolicy::FiscalYearly => 'FY'.$this->fiscalYearLabel($date, $fyStartMonth),
        };
    }

    private function fiscalYearLabel(CarbonImmutable $date, int $fyStartMonth): string
    {
        $month = (int) $date->format('n');
        $year = (int) $date->format('Y');
        $startYear = $month >= $fyStartMonth ? $year : $year - 1;

        if ($fyStartMonth === 1) {
            return (string) $startYear;
        }

        $endShort = substr((string) ($startYear + 1), -2);

        return "{$startYear}-{$endShort}";
    }

    /**
     * @param  array{org: string, inst: string, branch: string, fiscal_year_start_month: int, timezone: string}  $codes
     */
    private function formatNumber(
        string $format,
        int $defaultPadding,
        int $value,
        CarbonImmutable $date,
        int $fyStartMonth,
        array $codes,
    ): string {
        $replaced = strtr($format, [
            '{ORG}' => $codes['org'],
            '{INST}' => $codes['inst'],
            '{BRANCH}' => $codes['branch'],
            '{YYYY}' => $date->format('Y'),
            '{YY}' => $date->format('y'),
            '{MM}' => $date->format('m'),
            '{FY}' => $this->fiscalYearLabel($date, $fyStartMonth),
        ]);

        return (string) preg_replace_callback(
            '/\{SEQ(?::(\d+))?\}/',
            static function (array $matches) use ($value, $defaultPadding): string {
                $width = isset($matches[1])
                    ? max(1, (int) $matches[1])
                    : max(1, $defaultPadding);

                return str_pad((string) $value, $width, '0', STR_PAD_LEFT);
            },
            $replaced,
        );
    }

    public function preview(string $format, int $nextValue, int $padding = 5): string
    {
        $context = Tenancy::current();
        $organizationId = $context->requireOrganization();
        $codes = $this->resolveCodes($organizationId, ScopeRef::organization($organizationId));
        $date = CarbonImmutable::now($codes['timezone']);

        return $this->formatNumber($format, $padding, $nextValue, $date, $codes['fiscal_year_start_month'], $codes);
    }
}
