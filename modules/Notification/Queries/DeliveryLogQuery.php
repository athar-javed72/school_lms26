<?php

declare(strict_types=1);

namespace Modules\Notification\Queries;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Notification\Models\NotificationDispatch;

/**
 * SCR-NTF-008 delivery log. Dispatches are partitioned by created_at, so a date window is always
 * applied (default: the last 30 days). Branch-scoped viewers see their branches plus
 * organization-level rows.
 */
final class DeliveryLogQuery
{
    public const DEFAULT_DAYS = 30;

    /**
     * @param  array{recipient?: string|null, event?: string|null, channel?: string|null, status?: string|null, from?: string|null, to?: string|null}  $filters
     * @param  list<int>|null  $branchIds  null for organization-wide visibility
     * @return LengthAwarePaginator<int, NotificationDispatch>
     */
    public function paginate(array $filters, ?array $branchIds, string $timezone, int $perPage = 50): LengthAwarePaginator
    {
        [$from, $to] = $this->window($filters, $timezone);

        return NotificationDispatch::query()
            ->where('created_at', '>=', $from)
            ->where('created_at', '<', $to)
            ->when($branchIds !== null, static function (Builder $query) use ($branchIds): void {
                $query->where(static function (Builder $scoped) use ($branchIds): void {
                    $scoped->whereNull('branch_id')->orWhereIn('branch_id', $branchIds ?? []);
                });
            })
            ->when($this->filled($filters, 'event'), static fn (Builder $query) => $query->where('event_key', $filters['event']))
            ->when($this->filled($filters, 'channel'), static fn (Builder $query) => $query->where('channel', $filters['channel']))
            ->when($this->filled($filters, 'status'), static fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($this->filled($filters, 'recipient'), static function (Builder $query) use ($filters): void {
                $needle = trim((string) $filters['recipient']);
                $query->where('recipient_address', 'like', '%'.addcslashes($needle, '%_\\').'%');
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @param  array{from?: string|null, to?: string|null}  $filters
     * @return array{0: CarbonImmutable, 1: CarbonImmutable} UTC bounds, end exclusive
     */
    public function window(array $filters, string $timezone): array
    {
        $today = CarbonImmutable::now($timezone)->startOfDay();

        $from = $this->parseDate($filters['from'] ?? null, $timezone) ?? $today->subDays(self::DEFAULT_DAYS - 1);
        $to = ($this->parseDate($filters['to'] ?? null, $timezone) ?? $today)->addDay();

        if ($to->lessThanOrEqualTo($from)) {
            $to = $from->addDay();
        }

        return [$from->utc(), $to->utc()];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function filled(array $filters, string $key): bool
    {
        return is_string($filters[$key] ?? null) && trim($filters[$key]) !== '';
    }

    private function parseDate(mixed $value, string $timezone): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('Y-m-d', $value, $timezone);

        return $date instanceof CarbonImmutable ? $date->startOfDay() : null;
    }
}
