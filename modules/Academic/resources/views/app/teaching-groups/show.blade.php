@component('layouts.app', ['title' => $teachingGroup->name])
    @if ($session)
        <x-slot:banner>
            <x-academic.session-banner :session="$session" :force="true" />
        </x-slot:banner>
    @endif

    <x-ui.page-header
        :title="$teachingGroup->name"
        :subtitle="($teachingGroup->academicClass?->displayName() ?? '').' · '.($teachingGroup->subject?->displayName() ?? '')"
    >
        <x-slot:actions>
            <x-ui.button :href="route('app.academic.teaching_groups.index', $session ? ['session' => $session->uuid] : [])" variant="secondary">
                {{ __('ui.go_back') }}
            </x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if (session('status'))
        <x-ui.alert tone="success" class="mb-4">{{ session('status') }}</x-ui.alert>
    @endif

    @if ($errors->any())
        <x-ui.alert tone="danger" class="mb-4">{{ $errors->first() }}</x-ui.alert>
    @endif

    <x-ui.card class="max-w-3xl">
        <div class="space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <x-ui.status-pill :status="$teachingGroup->is_active ? 'active' : 'inactive'" />
                @if ($teachingGroup->subject)
                    <x-ui.badge tone="info">{{ $teachingGroup->subject->displayName() }}</x-ui.badge>
                @endif
            </div>
            @can('delete', $teachingGroup)
                @if ($canEdit && $teachingGroup->is_active)
                    <form method="post" action="{{ route('app.academic.teaching_groups.deactivate', $teachingGroup) }}">
                        @csrf
                        <x-ui.button type="submit" variant="danger" size="sm">{{ __('academic::screens.common.deactivate') }}</x-ui.button>
                    </form>
                @elseif ($canReactivate && ! $teachingGroup->is_active && ($teachingGroup->academicClass?->is_active ?? false))
                    <form method="post" action="{{ route('app.academic.teaching_groups.reactivate', $teachingGroup) }}">
                        @csrf
                        <x-ui.button type="submit" variant="secondary" size="sm">{{ __('academic::screens.common.reactivate') }}</x-ui.button>
                    </form>
                @endif
            @endcan
        </div>

        <dl class="grid gap-3 text-sm md:grid-cols-3">
            <div>
                <dt class="text-ink-subtle">{{ __('academic::screens.classes.name') }}</dt>
                <dd class="font-medium text-ink">{{ $teachingGroup->academicClass?->displayName() }}</dd>
            </div>
            <div>
                <dt class="text-ink-subtle">{{ __('academic::screens.sections.capacity') }}</dt>
                <dd class="font-medium text-ink"><bdi dir="ltr">{{ $teachingGroup->capacity ?? '—' }}</bdi></dd>
            </div>
            <div>
                <dt class="text-ink-subtle">{{ __('academic::screens.sections.room') }}</dt>
                <dd class="font-medium text-ink"><bdi dir="ltr">{{ $teachingGroup->room?->code ?? '—' }}</bdi></dd>
            </div>
        </dl>

        @can('update', $teachingGroup)
            @if ($canEdit)
                <form method="post" action="{{ route('app.academic.teaching_groups.update', $teachingGroup) }}" class="grid gap-4 border-t border-border pt-4 md:grid-cols-3">
                    @csrf
                    @method('PUT')
                    <x-ui.field :label="__('academic::screens.teaching_groups.name')" for="edit_tg_name" :required="true">
                        <x-ui.input id="edit_tg_name" name="name" :value="$teachingGroup->name" maxlength="60" required />
                    </x-ui.field>
                    <x-ui.field :label="__('academic::screens.sections.capacity')" for="edit_tg_capacity">
                        <x-ui.input id="edit_tg_capacity" name="capacity" type="number" min="1" max="65535" :value="$teachingGroup->capacity" />
                    </x-ui.field>
                    <x-ui.field :label="__('academic::screens.sections.room')" for="edit_tg_room">
                        <select id="edit_tg_room" name="room_uuid" class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                            <option value="">{{ __('academic::screens.common.none') }}</option>
                            @foreach ($rooms as $room)
                                <option value="{{ $room->uuid }}" @selected($teachingGroup->room_id === $room->id)>{{ $room->code }} — {{ $room->name }}</option>
                            @endforeach
                        </select>
                    </x-ui.field>
                    <div class="md:col-span-3 flex justify-end">
                        <x-ui.button type="submit" variant="primary">{{ __('academic::screens.common.save_changes') }}</x-ui.button>
                    </div>
                </form>
            @elseif ($editBlockedReason)
                <x-ui.alert tone="info">{{ $editBlockedReason }}</x-ui.alert>
            @endif
        @endcan
        </div>
    </x-ui.card>
@endcomponent
