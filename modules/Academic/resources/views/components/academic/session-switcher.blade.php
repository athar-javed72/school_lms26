@php
    $swUser = auth()->user();
    $swContext = app(\Modules\Core\Tenancy\TenantContext::class);
    $swCanView = $swUser !== null
        && $swContext->hasOrganization()
        && \Illuminate\Support\Facades\Route::has('app.academic.session_context.switch')
        && $swUser->can('viewAny', \Modules\Academic\Models\AcademicSession::class);
@endphp

@if ($swCanView)
    @php
        $swResolver = app(\Modules\Academic\Contracts\CurrentSessionResolver::class);
        $swAllBranches = (bool) ($chromeAllBranches ?? false);
        $swActiveBranch = $chromeActiveBranch ?? null;
        $swInstitution = $swActiveBranch instanceof \Modules\Organization\Models\Branch
            ? \Modules\Organization\Models\Institution::query()->find($swActiveBranch->institution_id)
            : null;
        $swCurrentByInst = $swAllBranches ? $swResolver->currentByInstitution() : [];
        $swSessions = (! $swAllBranches && $swInstitution instanceof \Modules\Organization\Models\Institution)
            ? \Modules\Academic\Models\AcademicSession::query()
                ->where('institution_id', $swInstitution->id)
                ->orderByDesc('starts_on')
                ->orderBy('track')
                ->get()
            : collect();
        $swCurrent = (! $swAllBranches && $swInstitution instanceof \Modules\Organization\Models\Institution)
            ? $swResolver->currentForInstitution($swInstitution)
            : null;
        $swSelectId = 'active_session_uuid_'.\Illuminate\Support\Str::random(6);
    @endphp

    <div class="flex min-w-0 items-center gap-2 border-s border-border ps-2" data-session-switcher>
        @if ($swAllBranches)
            @php
                $swInstitutions = \Modules\Organization\Models\Institution::query()->where('is_active', true)->orderBy('name')->get()->keyBy('id');
            @endphp
            @if ($swCurrentByInst === [])
                <span class="truncate text-ink-subtle">{{ __('academic::screens.switcher.no_session') }}</span>
            @else
                <span class="flex flex-wrap items-center gap-x-2 gap-y-0.5 truncate">
                    @foreach ($swCurrentByInst as $instId => $instSession)
                        @php $instRow = $swInstitutions->get($instId); @endphp
                        @if ($instRow)
                            <span class="inline-flex items-center gap-1 whitespace-nowrap">
                                <span class="text-ink-subtle">{{ app()->getLocale() === 'ur' && $instRow->name_ur ? $instRow->name_ur : $instRow->name }}:</span>
                                @if ($instSession)
                                    <bdi dir="ltr" class="font-medium text-ink">{{ $instSession->name }}</bdi>
                                @else
                                    <span class="text-ink-subtle">{{ __('academic::screens.switcher.no_session') }}</span>
                                @endif
                            </span>
                        @endif
                    @endforeach
                </span>
            @endif
        @elseif ($swInstitution === null || $swSessions->isEmpty())
            <span class="truncate text-ink-subtle">{{ __('academic::screens.switcher.no_session') }}</span>
        @else
            <form method="post" action="{{ route('app.academic.session_context.switch') }}" class="flex min-w-0 items-center gap-1.5">
                @csrf
                <input type="hidden" name="institution_uuid" value="{{ $swInstitution->uuid }}">
                <label for="{{ $swSelectId }}" class="sr-only">{{ __('academic::screens.switcher.label') }}</label>
                <select
                    id="{{ $swSelectId }}"
                    name="session_uuid"
                    class="min-w-0 max-w-44 rounded-md border border-border bg-surface px-2 py-1 text-xs md:text-sm text-ink"
                >
                    @foreach ($swSessions as $swSession)
                        <option value="{{ $swSession->uuid }}" @selected($swCurrent && $swCurrent->id === $swSession->id)>
                            {{ $swSession->name }} ({{ $swSession->status->label() }})
                        </option>
                    @endforeach
                </select>
                <x-ui.button type="submit" size="sm" variant="secondary">{{ __('academic::screens.switcher.switch') }}</x-ui.button>
            </form>
        @endif
    </div>
@endif
