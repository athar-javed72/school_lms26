@component('layouts.app', ['title' => __('identity::screens.users.title')])
    <x-ui.page-header :title="__('identity::screens.users.title')">
        <x-slot:actions>
            @if (auth()->user() !== null && app(\Modules\Core\Contracts\Authorization\PermissionChecker::class)->can(auth()->user(), 'identity.user.import'))
                <x-ui.button :href="route('app.import_export.import_jobs.create', ['type' => 'users'])" variant="secondary" icon="upload">
                    {{ __('identity::screens.imports.users.button') }}
                </x-ui.button>
            @endif
            @can('create', \Modules\Identity\Models\User::class)
                <x-ui.button :href="route('app.identity.users.create')" variant="primary">
                    {{ __('identity::screens.users.create') }}
                </x-ui.button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <form method="get" class="mb-6 grid gap-3 md:grid-cols-4">
        <x-ui.field :label="__('identity::screens.users.search')" for="search">
            <x-ui.input name="search" id="search" :value="$filters['search'] ?? ''" />
        </x-ui.field>
        <x-ui.field :label="__('identity::screens.users.status')" for="status">
            <select name="status" id="status" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm">
                <option value="">{{ __('ui.not_set') }}</option>
                @foreach (\Modules\Identity\Enums\UserStatus::cases() as $status)
                    <option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>
                        {{ $status->label() }}
                    </option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.field :label="__('identity::screens.users.role')" for="role_uuid">
            <select name="role_uuid" id="role_uuid" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm">
                <option value="">{{ __('ui.not_set') }}</option>
                @foreach ($roles as $role)
                    <option value="{{ $role->uuid }}" @selected(($filters['role_uuid'] ?? '') === $role->uuid)>
                        {{ $role->localizedName() }}
                    </option>
                @endforeach
            </select>
        </x-ui.field>
        <div class="flex items-end gap-2">
            <x-ui.button type="submit" variant="secondary">{{ __('ui.search') }}</x-ui.button>
        </div>
    </form>

  @if ($users->isEmpty())
        <x-ui.empty-state :title="__('identity::screens.users.empty')" />
    @else
        <x-ui.table :caption="__('identity::screens.users.title')">
            <x-slot:head>
                <tr>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('identity::screens.users.fields.name') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('identity::screens.users.status') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('identity::screens.users.last_login') }}</th>
                    <th scope="col" class="px-4 py-3 text-end"><span class="sr-only">{{ __('ui.actions') }}</span></th>
                </tr>
            </x-slot:head>
            @foreach ($users as $user)
                <tr>
                    <td>
                        <a href="{{ route('app.identity.users.show', $user) }}" class="font-medium text-ink hover:underline">
                            {{ $user->name }}
                        </a>
                        @if ($user->status === \Modules\Identity\Enums\UserStatus::Locked)
                            <x-ui.badge tone="warning" class="ms-2">{{ __('identity::screens.users.locked') }}</x-ui.badge>
                        @endif
                    </td>
                    <td><x-ui.status-pill :tone="$user->status === \Modules\Identity\Enums\UserStatus::Active ? 'success' : 'neutral'">{{ $user->status->label() }}</x-ui.status-pill></td>
                    <td class="text-ink-muted">{{ $user->last_login_at?->timezone(config('app.timezone'))->format('d M Y H:i') ?? '—' }}</td>
                    <td class="text-end">
                        <x-ui.button :href="route('app.identity.users.show', $user)" size="sm" variant="ghost">{{ __('ui.confirm') }}</x-ui.button>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <div class="mt-4">{{ $users->links() }}</div>
    @endif
@endcomponent