@can('manage', $user)
    <div class="mt-8 space-y-3">
        <h2 class="text-base font-semibold text-ink">{{ __('identity::screens.users.manage') }}</h2>
        <form method="post" action="{{ route('app.identity.users.manage', $user) }}" class="flex flex-wrap gap-3">
            @csrf
            <input type="hidden" name="action" value="unlock" />
            <input type="hidden" name="reason" value="Administrative unlock" />
            <x-ui.button type="submit" variant="secondary">Unlock</x-ui.button>
        </form>
        <form method="post" action="{{ route('app.identity.users.manage', $user) }}" class="flex flex-wrap gap-3">
            @csrf
            <input type="hidden" name="action" value="force_password" />
            <x-ui.button type="submit" variant="secondary">Force password change</x-ui.button>
        </form>
        <form method="post" action="{{ route('app.identity.users.manage', $user) }}" class="grid max-w-md gap-2">
            @csrf
            <input type="hidden" name="action" value="reset_two_factor" />
            <x-ui.field :label="__('ui.reason')" for="manage_reason">
                <x-ui.input name="reason" id="manage_reason" required />
            </x-ui.field>
            <x-ui.button type="submit" variant="secondary">Reset two-factor</x-ui.button>
        </form>
    </div>
@endcan