<?php

declare(strict_types=1);

namespace Modules\Platform\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Core\Enums\WebhookReceiptStatus;
use Modules\Core\Models\WebhookReceipt;
use Modules\Platform\Queries\FailedJobQuery;
use Throwable;

final class SystemHealthReader
{
    public function __construct(
        private readonly FailedJobQuery $failedJobQuery,
    ) {}

    /**
     * @return array{
     *     queues: list<array{name: string, size: int|null, wait: string|null}>|null,
     *     failed_jobs: list<array{uuid: string, queue: string, failed_at: string|null}>,
     *     gotenberg: string,
     *     webhook_failures: int
     * }
     */
    public function snapshot(): array
    {
        return [
            'queues' => $this->queues(),
            'failed_jobs' => $this->failedJobs(),
            'gotenberg' => $this->gotenberg(),
            'webhook_failures' => WebhookReceipt::query()
                ->where('status', WebhookReceiptStatus::Failed->value)
                ->count(),
        ];
    }

    /**
     * @return list<array{name: string, size: int|null, wait: string|null}>|null
     */
    private function queues(): ?array
    {
        try {
            $names = ['default'];
            $rows = [];

            foreach ($names as $name) {
                $rows[] = [
                    'name' => $name,
                    'size' => Queue::size($name),
                    'wait' => null,
                ];
            }

            return $rows;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return list<array{uuid: string, queue: string, failed_at: string|null}>
     */
    /**
     * @return list<array{uuid: string, queue: string, failed_at: string|null}>
     */
    private function failedJobs(): array
    {
        return $this->failedJobQuery->latest();
    }

    private function gotenberg(): string
    {
        $base = config('pdf.gotenberg_url');
        if (! is_string($base) || $base === '') {
            return 'unavailable';
        }

        try {
            $response = Http::timeout(2)->get(rtrim($base, '/').'/health');

            return $response->successful() ? 'ok' : 'unavailable';
        } catch (Throwable) {
            return 'unavailable';
        }
    }
}
