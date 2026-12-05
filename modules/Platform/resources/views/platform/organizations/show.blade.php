@component('layouts.platform', ['title' => $organization->display_name])
    <x-ui.page-header :title="$organization->display_name">
        <x-slot:actions>
            <x-ui.button :href="route('platform.platform.organizations.state', $organization)" variant="secondary">{{ __('platform::screens.organizations.state') }}</x-ui.button>
            <x-ui.button :href="route('platform.platform.organization_domains.index', $organization)" variant="secondary">{{ __('platform::screens.domains.title') }}</x-ui.button>
            <x-ui.button :href="route('platform.platform.module_entitlements.edit', $organization)" variant="secondary">{{ __('platform::screens.entitlements.title') }}</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <dl class="grid gap-3 text-sm md:grid-cols-2">
        <div><dt class="text-ink-muted">{{ __('platform::screens.organizations.legal_name') }}</dt><dd>{{ $organization->legal_name }}</dd></div>
        <div><dt class="text-ink-muted">{{ __('platform::screens.organizations.status') }}</dt><dd>{{ $organization->status->label() }}</dd></div>
        <div><dt class="text-ink-muted">{{ __('platform::screens.organizations.slug') }}</dt><dd>{{ $organization->slug }}</dd></div>
        <div><dt class="text-ink-muted">{{ __('platform::screens.organizations.branches') }}</dt><dd>{{ $branchCount }}</dd></div>
        <div><dt class="text-ink-muted">{{ __('platform::screens.organizations.plan') }}</dt><dd>{{ $subscription?->plan?->name ?? __('ui.not_set') }}</dd></div>
        <div><dt class="text-ink-muted">{{ __('platform::screens.usage.title') }}</dt><dd>{{ $usageCount }}</dd></div>
    </dl>
@endcomponent
