@component('layouts.platform', ['title' => __('platform::screens.organizations.title')])
    <x-ui.page-header :title="__('platform::screens.organizations.title')">
        <x-slot:actions>
            <x-ui.button :href="route('platform.platform.organizations.create')" variant="primary">
                {{ __('platform::screens.organizations.create') }}
            </x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <form method="get" class="mb-6 grid gap-3 md:grid-cols-3">
        <x-ui.field :label="__('platform::screens.organizations.search')" for="search">
            <x-ui.input name="search" id="search" :value="$search" />
        </x-ui.field>
        <x-ui.field :label="__('platform::screens.organizations.status')" for="status">
            <select name="status" id="status" class="w-full rounded-md border border-border bg-surface px-3 py-2 text-sm">
                <option value="">{{ __('ui.not_set') }}</option>
                @foreach (\Modules\Organization\Enums\OrganizationStatus::cases() as $state)
                    <option value="{{ $state->value }}" @selected($status === $state->value)>{{ $state->label() }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <div class="flex items-end">
            <x-ui.button type="submit" variant="secondary">{{ __('ui.search') }}</x-ui.button>
        </div>
    </form>

    @if ($organizations->isEmpty())
        <p class="text-sm text-ink-muted">{{ __('platform::screens.organizations.empty') }}</p>
    @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-border text-start">
                        <th class="py-2 text-start">{{ __('platform::screens.organizations.name') }}</th>
                        <th class="py-2 text-start">{{ __('platform::screens.organizations.slug') }}</th>
                        <th class="py-2 text-start">{{ __('platform::screens.organizations.status') }}</th>
                        <th class="py-2 text-start">{{ __('platform::screens.organizations.branches') }}</th>
                        <th class="py-2 text-start">{{ __('platform::screens.organizations.users') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($organizations as $organization)
                        <tr class="border-b border-border">
                            <td class="py-2">
                                <a class="text-primary-text" href="{{ route('platform.platform.organizations.show', $organization) }}">{{ $organization->display_name }}</a>
                            </td>
                            <td class="py-2">{{ $organization->slug }}</td>
                            <td class="py-2">{{ $organization->status->label() }}</td>
                            <td class="py-2">{{ $counts[$organization->id]['branches'] ?? 0 }}</td>
                            <td class="py-2">{{ $counts[$organization->id]['users'] ?? 0 }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $organizations->links() }}</div>
    @endif
@endcomponent
