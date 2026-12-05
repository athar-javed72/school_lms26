<?php

declare(strict_types=1);

namespace Modules\Platform\Http\Controllers\Platform;

use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Modules\Platform\Enums\AnnouncementAudience;
use Modules\Platform\Http\Controllers\Controller;
use Modules\Platform\Models\Plan;
use Modules\Platform\Models\PlatformAnnouncement;
use Modules\Platform\Services\PlatformAuditor;

final class AnnouncementController extends Controller
{
    public function index(): View
    {
        Gate::authorize('platform.announcement.view');

        return view('platform::platform.announcements.index', [
            'announcements' => PlatformAnnouncement::query()->latest('id')->paginate(25),
            'plans' => Plan::query()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, PlatformAuditor $auditor): RedirectResponse
    {
        Gate::authorize('platform.announcement.create');

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
            'audience' => ['required', 'in:all,plan'],
            'plan_id' => ['nullable', 'integer'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'publish' => ['nullable', 'boolean'],
        ]);

        if ($data['audience'] === AnnouncementAudience::Plan->value && (empty($data['plan_id']) || ! Plan::query()->whereKey($data['plan_id'])->exists())) {
            return back()->withErrors(['plan_id' => __('platform::errors.plan_not_found')])->withInput();
        }

        $announcement = PlatformAnnouncement::query()->create([
            'title' => $data['title'],
            'body' => $data['body'],
            'audience' => $data['audience'],
            'plan_id' => $data['audience'] === AnnouncementAudience::Plan->value ? (int) $data['plan_id'] : null,
            'starts_at' => $data['starts_at'] ?? null,
            'ends_at' => $data['ends_at'] ?? null,
            'published_at' => ($data['publish'] ?? false) ? CarbonImmutable::now() : null,
            'created_by' => $this->actorId(),
        ]);

        $auditor->record(
            action: 'platform.announcement.created',
            auditableType: 'platform_announcement',
            auditableId: (int) $announcement->id,
            auditableUuid: $announcement->uuid,
            oldValues: null,
            newValues: ['title' => $announcement->title, 'audience' => $announcement->audience->value],
            reason: null,
        );

        return redirect()
            ->route('platform.platform.announcements.index')
            ->with('toast', __('platform::screens.announcements.saved'));
    }
}
