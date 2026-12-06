@component('layouts.app', ['title' => __('settings::screens.hub_title')])
    <x-ui.page-header :title="__('settings::screens.hub_title')" :subtitle="__('settings::screens.hub_intro')" />

    <form method="get" class="mb-6 flex flex-wrap items-end gap-3">
        <x-ui.field :label="__('settings::screens.level')" for="scope">
            <select id="scope" name="scope" class="h-11 rounded-md border border-border-strong bg-surface px-3 text-sm">
                @foreach (['organization', 'institution', 'branch'] as $scopeKey)
                    <option value="{{ $scopeKey }}" @selected($scope['type']->value === $scopeKey)>{{ __('settings::screens.scopes.'.$scopeKey) }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.button type="submit" variant="secondary">{{ __('settings::screens.level') }}</x-ui.button>
    </form>

    <div class="grid gap-3 md:grid-cols-2">
        @foreach ($categories as $category)
            <a href="{{ route('app.settings.settings.edit', ['category' => $category['key']] + $scope['query']) }}" class="rounded-lg border border-border bg-surface p-4">
                <p class="font-medium text-ink">{{ __('settings::screens.categories.'.$category['key']) }}</p>
                <p class="mt-1 text-sm text-ink-muted">
                    @if ($category['overridden'] > 0)
                        {{ __('settings::screens.overridden') }}
                        <bdi dir="ltr">{{ $category['overridden'] }}</bdi>
                    @else
                        {{ __('settings::screens.inherited') }}
                    @endif
                </p>
            </a>
        @endforeach
        <a href="{{ route('app.settings.branding.edit') }}" class="rounded-lg border border-border bg-surface p-4">
            <p class="font-medium text-ink">{{ __('settings::screens.categories.branding') }}</p>
        </a>
        <a href="{{ route('app.settings.language.edit') }}" class="rounded-lg border border-border bg-surface p-4">
            <p class="font-medium text-ink">{{ __('settings::screens.language.title') }}</p>
        </a>
        <a href="{{ route('app.settings.terminology.index') }}" class="rounded-lg border border-border bg-surface p-4">
            <p class="font-medium text-ink">{{ __('settings::screens.terminology.title') }}</p>
        </a>
    </div>
@endcomponent
