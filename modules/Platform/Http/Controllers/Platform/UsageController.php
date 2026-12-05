<?php

declare(strict_types=1);

namespace Modules\Platform\Http\Controllers\Platform;

use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Modules\Platform\Http\Controllers\Controller;
use Modules\Platform\Models\UsageCounter;

final class UsageController extends Controller
{
    public function index(): View
    {
        Gate::authorize('platform.usage.view');

        $counters = UsageCounter::query()->orderByDesc('counter_date')->limit(100)->get();

        return view('platform::platform.usage.index', [
            'counters' => $counters,
        ]);
    }
}
