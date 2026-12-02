@component('layouts.app', ['title' => $user->name])
    <x-ui.page-header :title="$user->name">
        <x-slot:actions>
            @can('update', $user)
                <x-ui.button :href="route('app.identity.users.edit', $user)" variant="secondary">{{ __('identity::screens.users.edit') }}</x-ui.button>
            @endcan
            @php
                $actor = auth()->user();
                $canAssign = $actor instanceof \Modules\Identity\Models\User
                    && app(\Modules\Identity\Policies\UserRoleAssignmentPolicy::class)->assign($actor, $user);
            @endphp
            @if ($canAssign)
                <x-ui.button :href="route('app.identity.role_assignments.create', ['user' => $user->uuid])" variant="secondary">
                    {{ __('identity::screens.role_assignments.title') }}
                </x-ui.button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <nav class="mb-6 flex flex-wrap gap-2 border-b border-border pb-2 text-sm">
        @foreach (['assignments', 'overrides', 'effective', 'sessions', 'login_history'] as $key)
            <a
                href="{{ route('app.identity.users.show', ['user' => $user, 'tab' => $key]) }}"
                class="rounded-md px-3 py-1.5 {{ $tab === $key ? 'bg-surface-muted font-semibold text-ink' : 'text-ink-muted hover:bg-surface-muted' }}"
            >
                {{ __("identity::screens.users.tabs.{$key}") }}
            </a>
        @endforeach
    </nav>

    @if ($tab === 'assignments')
        @include('identity::app.users.partials.tab-assignments')
    @elseif ($tab === 'overrides')
        @include('identity::app.users.partials.tab-overrides')
    @elseif ($tab === 'effective')
        <x-ui.button :href="route('app.identity.effective_permissions.show', $user)" variant="primary">
            {{ __('identity::screens.effective_permissions.title') }}
        </x-ui.button>
    @elseif ($tab === 'sessions')
        <x-ui.alert tone="info">{{ __('identity::screens.users.sessions_placeholder') }}</x-ui.alert>
    @else
        <x-ui.alert tone="info">{{ __('identity::screens.users.login_history_placeholder') }}</x-ui.alert>
    @endif

    @include('identity::app.users.partials.manage-modal')
    @include('identity::app.users.partials.deactivate-modal')
@endcomponent