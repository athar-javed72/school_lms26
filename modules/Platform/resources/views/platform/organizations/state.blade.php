@component('layouts.platform', ['title' => __('platform::screens.organizations.state')])
    <x-ui.page-header :title="__('platform::screens.organizations.state')" />
    <form method="post" action="{{ route('platform.platform.organizations.state.update', $organization) }}" class="grid max-w-xl gap-4">
        @csrf
        <x-ui.field :label="__('platform::screens.organizations.status')" for="status" required>
            <select name="status" id="status" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm">
                @foreach (\Modules\Organization\Enums\OrganizationStatus::cases() as $state)
                    <option value="{{ $state->value }}" @selected($organization->status === $state)>{{ $state->label() }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.field :label="__('platform::screens.organizations.reason')" for="reason" required>
            <textarea name="reason" id="reason" rows="3" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm" required minlength="10"></textarea>
        </x-ui.field>
        <x-ui.field :label="__('platform::screens.organizations.confirmation')" for="confirmation" required>
            <x-ui.input name="confirmation" id="confirmation" required />
        </x-ui.field>
        <x-ui.button type="submit" variant="danger">{{ __('ui.confirm') }}</x-ui.button>
    </form>
@endcomponent
