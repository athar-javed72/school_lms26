@can('delete', $user)
    <div class="mt-8 border-t border-border pt-6">
        <x-ui.confirm-dialog
            :title="__('identity::screens.users.deactivate')"
            :confirm-label="__('identity::screens.users.deactivate')"
        >
            <x-slot:trigger>
                <x-ui.button type="button" variant="danger">{{ __('identity::screens.users.deactivate') }}</x-ui.button>
            </x-slot:trigger>
            <form method="post" action="{{ route('app.identity.users.deactivate', $user) }}" class="space-y-3">
                @csrf
                <x-ui.field :label="__('ui.reason')" for="deactivate_reason">
                    <x-ui.input name="reason" id="deactivate_reason" required />
                </x-ui.field>
                <x-ui.button type="submit" variant="danger">{{ __('ui.confirm') }}</x-ui.button>
            </form>
        </x-ui.confirm-dialog>
    </div>
@endcan