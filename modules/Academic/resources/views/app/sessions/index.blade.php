@component('layouts.app', ['title' => __('academic::screens.sessions.title')])
    <x-ui.page-header
        :title="__('academic::screens.sessions.title')"
        :subtitle="__('academic::screens.sessions.subtitle')"
    >
        <x-slot:actions>
            @can('create', $selectedInstitution ? [\Modules\Academic\Models\AcademicSession::class, $selectedInstitution] : \Modules\Academic\Models\AcademicSession::class)
                <x-ui.button
                    :href="route('app.academic.sessions.create', $selectedInstitution ? ['institution' => $selectedInstitution->uuid] : [])"
                    variant="primary"
                    icon="plus"
                >
                    {{ __('academic::screens.sessions.create_action') }}
                </x-ui.button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    @if (session('status'))
        <x-ui.alert tone="success" class="mb-4">{{ session('status') }}</x-ui.alert>
    @endif

    @if ($errors->any())
        <x-ui.alert tone="danger" class="mb-4">{{ $errors->first() }}</x-ui.alert>
    @endif

    <x-ui.card class="mb-4">
        <form method="get" action="{{ route('app.academic.sessions.index') }}" class="flex flex-wrap items-end gap-3">
            <x-ui.field :label="__('academic::screens.common.institution')" for="filter_institution">
                <select id="filter_institution" name="institution" class="min-h-11 rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                    <option value="">{{ __('academic::screens.common.all_institutions') }}</option>
                    @foreach ($institutions as $institution)
                        <option value="{{ $institution->uuid }}" @selected($selectedInstitution?->uuid === $institution->uuid)>
                            {{ app()->getLocale() === 'ur' && $institution->name_ur ? $institution->name_ur : $institution->name }}
                        </option>
                    @endforeach
                </select>
            </x-ui.field>

            <x-ui.field :label="__('academic::screens.common.track')" for="filter_track">
                <select id="filter_track" name="track" class="min-h-11 rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                    <option value="">{{ __('academic::screens.common.all_tracks') }}</option>
                    @foreach ($tracks as $track)
                        <option value="{{ $track->value }}" @selected($trackFilter === $track)>
                            {{ $track->label() }}
                        </option>
                    @endforeach
                </select>
            </x-ui.field>

            <x-ui.field :label="__('academic::screens.common.status')" for="filter_status">
                <select id="filter_status" name="status" class="min-h-11 rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                    <option value="">{{ __('academic::screens.common.all_statuses') }}</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status->value }}" @selected($statusFilter === $status)>
                            {{ $status->label() }}
                        </option>
                    @endforeach
                </select>
            </x-ui.field>

            <div class="flex flex-wrap items-center gap-2">
                <x-ui.button type="submit" variant="secondary" icon="filter">
                    {{ __('academic::screens.common.apply_filters') }}
                </x-ui.button>
                <x-ui.button :href="route('app.academic.sessions.index')" variant="ghost">
                    {{ __('ui.clear_filters') }}
                </x-ui.button>
            </div>
        </form>
    </x-ui.card>

    @if ($sessions->isEmpty())
        <x-ui.empty-state
            :title="__('academic::screens.sessions.empty_title')"
            :body="__('academic::screens.sessions.empty_body')"
        />
    @else
        <x-ui.table :caption="__('academic::screens.sessions.title')">
            <x-slot:head>
                <tr>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.sessions.name') }}</th>
                    <th scope="col" class="min-w-48 px-4 py-3 text-start">{{ __('academic::screens.common.institution') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.common.track') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.sessions.dates') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.common.status') }}</th>
                    <th scope="col" class="px-4 py-3 text-end">{{ __('ui.actions') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($sessions as $session)
                @php
                    $instName = $session->institution
                        ? (app()->getLocale() === 'ur' && $session->institution->name_ur ? $session->institution->name_ur : $session->institution->name)
                        : '';
                    $trackTone = match ($session->track->value) {
                        'cambridge' => 'info',
                        'national' => 'primary',
                        default => 'neutral',
                    };
                @endphp
                <tr>
                    <td class="px-4 py-3 font-medium text-ink whitespace-nowrap">
                        <bdi dir="ltr" class="whitespace-nowrap">{{ $session->name }}</bdi>
                    </td>
                    <td class="min-w-48 px-4 py-3 text-ink-muted">{{ $instName }}</td>
                    <td class="px-4 py-3">
                        <x-ui.badge :tone="$trackTone">{{ $session->track->label() }}</x-ui.badge>
                    </td>
                    <td class="px-4 py-3 text-sm text-ink-muted">
                        <x-ui.date :value="$session->starts_on" />
                        <span class="mx-1">—</span>
                        <x-ui.date :value="$session->ends_on" />
                    </td>
                    <td class="px-4 py-3">
                        <x-ui.status-pill :status="$session->status" />
                    </td>
                    <td class="px-4 py-3 text-end">
                        <div class="inline-flex flex-wrap items-center justify-end gap-2">
                            @can('update', $session)
                                @if ($session->status->value !== 'closed')
                                    <x-ui.button :href="route('app.academic.sessions.edit', $session)" variant="secondary" size="sm">
                                        {{ __('academic::screens.common.edit') }}
                                    </x-ui.button>
                                @endif
                            @endcan

                            @can('manage', $session)
                                @if ($session->status->value === 'planning')
                                    <x-ui.button :href="route('app.academic.sessions.activate', $session)" variant="secondary" size="sm" icon="check-circle">
                                        {{ __('academic::screens.sessions.activate_action') }}
                                    </x-ui.button>
                                @elseif ($session->status->value === 'active')
                                    <form method="post" action="{{ route('app.academic.sessions.start_closing', $session) }}">
                                        @csrf
                                        <x-ui.button type="submit" variant="secondary" size="sm">
                                            {{ __('academic::screens.sessions.start_closing_action') }}
                                        </x-ui.button>
                                    </form>
                                @elseif ($session->status->value === 'closing')
                                    <x-ui.confirm-dialog
                                        :level="3"
                                        :title="__('academic::screens.sessions.close_confirm_title')"
                                        :description="__('academic::screens.sessions.close_confirm_body', ['name' => $session->name])"
                                        :confirmText="$session->name"
                                        :confirmLabel="__('academic::screens.sessions.close_action')"
                                        :action="route('app.academic.sessions.close', $session)"
                                        method="POST"
                                    >
                                        <x-slot:trigger>
                                            <x-ui.button type="button" variant="danger" size="sm" icon="lock">
                                                {{ __('academic::screens.sessions.close_action') }}
                                            </x-ui.button>
                                        </x-slot:trigger>
                                    </x-ui.confirm-dialog>
                                @endif
                            @endcan

                            @can('delete', $session)
                                @if ($session->status->value === 'planning')
                                    <form method="post" action="{{ route('app.academic.sessions.destroy', $session) }}">
                                        @csrf
                                        @method('DELETE')
                                        <x-ui.button type="submit" variant="ghost" size="sm">
                                            {{ __('academic::screens.common.delete') }}
                                        </x-ui.button>
                                    </form>
                                @endif
                            @endcan
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <div class="mt-4">{{ $sessions->links() }}</div>
    @endif
@endcomponent
