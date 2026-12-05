@component('layouts.app', ['title' => __('organization::screens.branches.deactivate')])
    <x-ui.page-header :title="__('organization::screens.branches.deactivate')" />
    <form method="post" action="{{ route('app.organization.branches.deactivate.store', $branch) }}" class="grid max-w-xl gap-4">
        @csrf
        <p class="text-sm">{{ $branch->name }}</p>
        <x-ui.field :label="__('organization::screens.branches.reason')" for="reason" required>
            <textarea name="reason" id="reason" rows="3" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm" required minlength="10"></textarea>
        </x-ui.field>
        <x-ui.field :label="__('organization::screens.branches.confirmation')" for="confirmation" required>
            <x-ui.input name="confirmation" id="confirmation" required />
        </x-ui.field>
        <x-ui.button type="submit" variant="danger">{{ __('ui.confirm') }}</x-ui.button>
    </form>
@endcomponent
