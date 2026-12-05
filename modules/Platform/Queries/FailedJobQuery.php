<?php

declare(strict_types=1);

namespace Modules\Platform\Queries;

use Illuminate\Support\Facades\DB;
use Throwable;

final class FailedJobQuery
{
    /**
     * @return list<array{uuid: string, queue: string, failed_at: string|null}>
     */
    public function latest(int $limit = 20): array
    {
        try {
            $rows = DB::table('failed_jobs')->orderByDesc('failed_at')->limit($limit)->get();
        } catch (Throwable) {
            return [];
        }

        $jobs = [];
        foreach ($rows as $row) {
            $uuid = isset($row->uuid) && is_string($row->uuid) ? $row->uuid : '';
            $queue = isset($row->queue) && is_string($row->queue) ? $row->queue : '';
            $failedAt = isset($row->failed_at) ? (string) $row->failed_at : null;
            if ($uuid === '') {
                continue;
            }
            $jobs[] = ['uuid' => $uuid, 'queue' => $queue, 'failed_at' => $failedAt];
        }

        return $jobs;
    }
}
