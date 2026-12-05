@component('layouts.platform', ['title' => __('platform::screens.domains.title')])
    <x-ui.page-header :title="__('platform::screens.domains.title')" />
    <p class="mb-4 text-sm text-ink-muted">{{ __('platform::screens.domains.custom_later') }}</p>
    <ul class="mb-6 space-y-2 text-sm">
        @foreach ($domains as $domain)
            <li>
                {{ $domain->domain }}
                @if ($domain->is_primary) — {{ __('platform::screens.domains.primary') }} @endif
                @if ($domain->redirect_until) — {{ __('platform::screens.domains.redirect_until') }} {{ $domain->redirect_until }} @endif
            </li>
        @endforeach
    </ul>
    <form method="post" action="{{ route('platform.platform.organization_domains.update', $organization) }}" class="grid max-w-xl gap-4">
        @csrf
        <x-ui.field :label="__('platform::screens.domains.slug')" for="slug" required>
            <x-ui.input name="slug" id="slug" :value="$organization->slug" required />
        </x-ui.field>
        <x-ui.field :label="__('platform::screens.domains.reason')" for="reason" required>
            <textarea name="reason" id="reason" rows="3" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm" required minlength="10"></textarea>
        </x-ui.field>
        <x-ui.button type="submit">{{ __('organization::screens.save') }}</x-ui.button>
    </form>
@endcomponent
