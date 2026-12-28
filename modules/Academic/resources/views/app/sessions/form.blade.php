@php
    $isEdit = $session !== null;
    $isPlanning = ! $isEdit || $session->status->value === 'planning';
    $title = $isEdit ? __('academic::screens.sessions.edit_title') : __('academic::screens.sessions.create_title');
@endphp

@component('layouts.app', ['title' => $title])
    <x-ui.page-header
        :title="$title"
        :subtitle="$isEdit ? $session->name : __('academic::screens.sessions.form_subtitle')"
    >
        <x-slot:actions>
            <x-ui.button :href="route('app.academic.sessions.index')" variant="secondary">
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

    @if ($isEdit && ! $isPlanning)
        <x-ui.alert tone="warning" class="mb-4">
            {{ __('academic::screens.sessions.dates_locked_notice') }}
        </x-ui.alert>
    @endif

    <x-ui.card class="max-w-3xl">
        <form
            method="post"
            action="{{ $isEdit ? route('app.academic.sessions.update', $session) : route('app.academic.sessions.store') }}"
            class="space-y-5"
        >
            @csrf
            @if ($isEdit)
                @method('PUT')
            @endif

            <div class="grid gap-4 md:grid-cols-2">
                <x-ui.field :label="__('academic::screens.common.institution')" for="session_institution" :required="! $isEdit">
                    @if ($isEdit)
                        <x-ui.input
                            id="session_institution"
                            name="institution_display"
                            :value="$selectedInstitution ? (app()->getLocale() === 'ur' && $selectedInstitution->name_ur ? $selectedInstitution->name_ur : $selectedInstitution->name) : ''"
                            disabled
                        />
                    @else
                        <select id="session_institution" name="institution_uuid" required class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                            @foreach ($institutions as $institution)
                                <option value="{{ $institution->uuid }}" @selected(old('institution_uuid', $selectedInstitution?->uuid) === $institution->uuid)>
                                    {{ app()->getLocale() === 'ur' && $institution->name_ur ? $institution->name_ur : $institution->name }}
                                </option>
                            @endforeach
                        </select>
                    @endif
                </x-ui.field>

                <x-ui.field :label="__('academic::screens.common.track')" for="session_track" :required="! $isEdit">
                    @if ($isEdit)
                        <x-ui.input
                            id="session_track"
                            name="track_display"
                            :value="$session->track->label()"
                            disabled
                        />
                    @else
                        <select id="session_track" name="track" required class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                            @foreach ($tracks as $track)
                                <option value="{{ $track->value }}" @selected(old('track', $defaultTrack->value) === $track->value)>
                                    {{ $track->label() }}
                                </option>
                            @endforeach
                        </select>
                    @endif
                </x-ui.field>
            </div>

            <x-ui.field :label="__('academic::screens.sessions.name')" for="session_name" :required="true">
                <x-ui.input
                    id="session_name"
                    name="name"
                    :value="old('name', $session?->name ?? $defaults['suggested_name'] ?? '')"
                    :disabled="! $isPlanning"
                    maxlength="30"
                    dir="ltr"
                    required
                />
            </x-ui.field>

            <div class="grid gap-4 md:grid-cols-2">
                <x-ui.field :label="__('academic::screens.sessions.starts_on')" for="starts_on" :required="true">
                    <x-ui.input
                        id="starts_on"
                        name="starts_on"
                        type="date"
                        :value="old('starts_on', $session?->starts_on?->toDateString() ?? (isset($defaults) ? $defaults['starts_on']->toDateString() : ''))"
                        :disabled="! $isPlanning"
                        required
                    />
                </x-ui.field>

                <x-ui.field :label="__('academic::screens.sessions.ends_on')" for="ends_on" :required="true">
                    <x-ui.input
                        id="ends_on"
                        name="ends_on"
                        type="date"
                        :value="old('ends_on', $session?->ends_on?->toDateString() ?? (isset($defaults) ? $defaults['ends_on']->toDateString() : ''))"
                        :disabled="! $isPlanning"
                        required
                    />
                </x-ui.field>
            </div>

            <div class="grid gap-4 md:grid-cols-3">
                <x-ui.field :label="__('academic::screens.sessions.admission_opens_on')" for="admission_opens_on">
                    <x-ui.input
                        id="admission_opens_on"
                        name="admission_opens_on"
                        type="date"
                        :value="old('admission_opens_on', $session?->admission_opens_on?->toDateString() ?? (isset($defaults) ? $defaults['admission_opens_on']->toDateString() : ''))"
                        :disabled="! $isPlanning"
                    />
                </x-ui.field>

                <x-ui.field :label="__('academic::screens.sessions.admission_closes_on')" for="admission_closes_on">
                    <x-ui.input
                        id="admission_closes_on"
                        name="admission_closes_on"
                        type="date"
                        :value="old('admission_closes_on', $session?->admission_closes_on?->toDateString() ?? (isset($defaults) ? $defaults['admission_closes_on']->toDateString() : ''))"
                        :disabled="! $isPlanning"
                    />
                </x-ui.field>

                <x-ui.field :label="__('academic::screens.sessions.promotion_date')" for="promotion_date">
                    <x-ui.input
                        id="promotion_date"
                        name="promotion_date"
                        type="date"
                        :value="old('promotion_date', $session?->promotion_date?->toDateString() ?? (isset($defaults) ? $defaults['promotion_date']->toDateString() : ''))"
                        :disabled="! $isPlanning"
                    />
                </x-ui.field>
            </div>

            <x-ui.field :label="__('ui.reason')" for="session_reason">
                <x-ui.input id="session_reason" name="reason" :value="old('reason')" maxlength="500" />
            </x-ui.field>

            <div class="flex flex-wrap items-center justify-end gap-3 border-t border-border pt-4">
                <x-ui.button :href="route('app.academic.sessions.index')" variant="secondary">
                    {{ __('ui.cancel') }}
                </x-ui.button>
                @if ($isPlanning)
                    <x-ui.button type="submit" variant="primary" icon="check">
                        {{ $isEdit ? __('academic::screens.common.save_changes') : __('academic::screens.sessions.create_action') }}
                    </x-ui.button>
                @else
                    <x-ui.button type="button" variant="primary" disabled>
                        {{ __('academic::screens.sessions.locked_button') }}
                    </x-ui.button>
                @endif
            </div>
        </form>
    </x-ui.card>
@endcomponent
