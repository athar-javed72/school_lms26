@component('layouts.app', ['title' => __('identity::screens.effective_permissions.title')])
    <x-ui.page-header :title="__('identity::screens.effective_permissions.title')" :subtitle="$user->name" />

    <form method="get" class="mb-6 flex flex-wrap items-end gap-3">
        <x-ui.field :label="__('identity::screens.effective_permissions.branch')">
            <select name="branch_id" class="rounded-md border border-border bg-surface px-3 py-2 text-sm">
                <option value="">{{ __('ui.not_set') }}</option>
                @foreach ($branches as $branch)
                    <option value="{{ $branch->id }}" @selected((int) $branchId === $branch->id)>{{ $branch->name }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.button type="submit" variant="secondary">{{ __('ui.search') }}</x-ui.button>
    </form>

    @if ($grouped->isEmpty())
        <x-ui.empty-state :title="__('identity::screens.effective_permissions.empty')" />
    @else
        @foreach ($grouped as $module => $rows)
            <section class="mb-6">
                <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-ink-muted">{{ $module }}</h2>
                <x-ui.table>
                    <x-slot:head>
                        <tr>
                            <th class="px-4 py-3 text-start">{{ __('identity::screens.effective_permissions.permission') }}</th>
                            <th class="px-4 py-3 text-start">{{ __('identity::screens.effective_permissions.visibility') }}</th>
                            <th class="px-4 py-3 text-start">{{ __('identity::screens.effective_permissions.source') }}</th>
                        </tr>
                    </x-slot:head>
                    @foreach ($rows as $row)
                        <tr>
                            <td>
                                {{ $row['label'] }}
                                @if ($row['sensitive'])
                                    <span class="text-xs text-warning">S</span>
                                @endif
                            </td>
                            <td>{{ $row['visibility'] }}</td>
                            <td>{{ $row['source'] }}</td>
                        </tr>
                    @endforeach
                </x-ui.table>
            </section>
        @endforeach
    @endif
@endcomponent