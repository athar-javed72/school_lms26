@props([
    'session' => null,
    'force' => false,
])

@php
    $sbSession = $session;
    $sbShow = false;

    if ($sbSession instanceof \Modules\Academic\Models\AcademicSession && $force) {
        $sbShow = in_array($sbSession->status->value, ['closed', 'closing'], true);
    } elseif ($sbSession === null) {
        $sbUser = auth()->user();
        $sbContext = app(\Modules\Core\Tenancy\TenantContext::class);
        $sbActiveBranch = $chromeActiveBranch ?? null;
        if (
            $sbUser !== null
            && $sbContext->hasOrganization()
            && ! ($chromeAllBranches ?? false)
            && $sbActiveBranch instanceof \Modules\Organization\Models\Branch
            && $sbUser->can('viewAny', \Modules\Academic\Models\AcademicSession::class)
        ) {
            $sbInstitution = \Modules\Organization\Models\Institution::query()->find($sbActiveBranch->institution_id);
            if ($sbInstitution instanceof \Modules\Organization\Models\Institution) {
                $sbResolver = app(\Modules\Academic\Contracts\CurrentSessionResolver::class);
                if ($sbResolver->isNonDefault($sbInstitution)) {
                    $sbSession = $sbResolver->currentForInstitution($sbInstitution);
                    $sbShow = $sbSession instanceof \Modules\Academic\Models\AcademicSession;
                }
            }
        }
    }
@endphp

@if ($sbShow && $sbSession instanceof \Modules\Academic\Models\AcademicSession)
    @php
        $sbTone = match ($sbSession->status->value) {
            'closed' => 'period-locked',
            'closing' => 'warning',
            default => 'info',
        };
        $sbTextKey = match ($sbSession->status->value) {
            'closed' => 'academic::screens.banners.closed',
            'closing' => 'academic::screens.banners.closing',
            default => 'academic::screens.banners.planning',
        };
    @endphp
    <x-ui.banner :tone="$sbTone" data-session-banner="{{ $sbSession->status->value }}">
        {{ __($sbTextKey, ['name' => $sbSession->name]) }}
    </x-ui.banner>
@endif
