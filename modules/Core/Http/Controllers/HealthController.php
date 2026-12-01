<?php

declare(strict_types=1);

namespace Modules\Core\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Modules\Core\Services\ReadinessChecker;

final class HealthController
{
    public function __invoke(ReadinessChecker $checker): JsonResponse
    {
        $result = $checker->check();

        return response()->json(
            $result['payload'],
            $result['healthy'] ? 200 : 503,
        );
    }
}
