@component('layouts.platform', ['title' => __('identity::screens.platform_users.title')])
    <x-ui.page-header :title="__('identity::screens.platform_users.title')" />
    <p class="mb-4 text-sm text-ink-muted">{{ __('identity::screens.platform_users.two_factor') }}</p>
    <form method="post" action="{{ route('platform.identity.platform_users.store') }}" class="mb-8 grid max-w-xl gap-4">
        @csrf
        <x-ui.field :label="__('identity::screens.platform_users.name')" for="name" required>
            <x-ui.input name="name" id="name" required />
        </x-ui.field>
        <x-ui.field :label="__('identity::screens.platform_users.email')" for="email" required>
            <x-ui.input name="email" id="email" type="email" required />
        </x-ui.field>
        <x-ui.field :label="__('identity::screens.platform_users.role')" for="role" required>
            <select name="role" id="role" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm" required>
                @foreach ($roles as $role)
                    <option value="{{ $role->slug }}">{{ $role->localizedName() }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.field :label="__('identity::screens.platform_users.reason')" for="reason" required>
            <textarea name="reason" id="reason" rows="3" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm" required minlength="10"></textarea>
        </x-ui.field>
        <x-ui.button type="submit">{{ __('identity::screens.platform_users.save') }}</x-ui.button>
    </form>
    @forelse ($users as $user)
        @php $assignment = $assignments->get($user->id); @endphp
        <p class="text-sm">{{ $user->name }} — {{ $user->email }} — {{ $assignment?->role?->localizedName() }}</p>
    @empty
        <p class="text-sm text-ink-muted">{{ __('identity::screens.platform_users.empty') }}</p>
    @endforelse
@endcomponent
