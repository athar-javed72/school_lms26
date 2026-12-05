@component('layouts.platform', ['title' => __('platform::screens.entitlements.title')])
    <x-ui.page-header :title="__('platform::screens.entitlements.title')" />
    @if (! $organization)
        <ul class="space-y-2 text-sm">
            @foreach ($organizations as $item)
                <li><a class="text-primary-text" href="{{ route('platform.platform.module_entitlements.edit', $item) }}">{{ $item->display_name }}</a></li>
            @endforeach
        </ul>
    @else
        <form method="post" action="{{ route('platform.platform.module_entitlements.update', $organization) }}" class="grid max-w-xl gap-4">
            @csrf
            <x-ui.field :label="__('platform::screens.entitlements.module')" for="module_key" required>
                <select name="module_key" id="module_key" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm" required>
                    @foreach ($modules as $module)
                        @if ($module['tier'] !== 'core')
                            <option value="{{ $module['key'] }}">{{ $module['key'] }}</option>
                        @endif
                    @endforeach
                </select>
            </x-ui.field>
            <x-ui.field :label="__('platform::screens.entitlements.enabled')" for="is_enabled" required>
                <select name="is_enabled" id="is_enabled" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm">
                    <option value="1">{{ __('ui.yes') }}</option>
                    <option value="0">{{ __('ui.no') }}</option>
                </select>
            </x-ui.field>
            <x-ui.field :label="__('platform::screens.entitlements.ends_on')" for="ends_on">
                <x-ui.input name="ends_on" id="ends_on" type="date" />
            </x-ui.field>
            <x-ui.field :label="__('platform::screens.entitlements.reason')" for="reason" required>
                <textarea name="reason" id="reason" rows="3" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm" required minlength="10"></textarea>
            </x-ui.field>
            <x-ui.button type="submit">{{ __('organization::screens.save') }}</x-ui.button>
        </form>
    @endif
@endcomponent
