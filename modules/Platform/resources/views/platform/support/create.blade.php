@component('layouts.platform', ['title' => __('platform::screens.support.request')])
    <x-ui.page-header :title="__('platform::screens.support.request')" />
    <form method="post" action="{{ route('platform.platform.support_access.store') }}" class="grid max-w-xl gap-4">
        @csrf
        <x-ui.field :label="__('platform::screens.support.organization')" for="organization_uuid" required>
            <select name="organization_uuid" id="organization_uuid" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm" required>
                @foreach ($organizations as $organization)
                    <option value="{{ $organization->uuid }}">{{ $organization->display_name }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.field :label="__('platform::screens.support.target_email')" for="target_email" required>
            <x-ui.input name="target_email" id="target_email" type="email" required />
        </x-ui.field>
        <x-ui.field :label="__('platform::screens.support.duration')" for="duration_hours" required>
            <x-ui.input name="duration_hours" id="duration_hours" type="number" value="2" min="1" max="8" required />
        </x-ui.field>
        <x-ui.field :label="__('platform::screens.support.reason')" for="reason" required>
            <textarea name="reason" id="reason" rows="3" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm" required minlength="10"></textarea>
        </x-ui.field>
        <x-ui.button type="submit">{{ __('platform::screens.support.request') }}</x-ui.button>
    </form>
@endcomponent
