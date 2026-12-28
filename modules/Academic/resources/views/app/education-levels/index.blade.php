@component('layouts.app', ['title' => __('academic::screens.levels.title')])
    <x-ui.page-header
        :title="__('academic::screens.levels.title')"
        :subtitle="__('academic::screens.levels.subtitle')"
    >
        <x-slot:actions>
            <x-ui.button
                :href="route('app.academic.study_groups.index', $selectedInstitution ? ['institution' => $selectedInstitution->uuid] : [])"
                variant="secondary"
                icon="boxes"
            >
                {{ __('academic::screens.groups.title') }}
            </x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if (session('status'))
        <x-ui.alert tone="success" class="mb-4">{{ session('status') }}</x-ui.alert>
    @endif

    @if ($errors->any())
        <x-ui.alert tone="danger" class="mb-4">{{ $errors->first() }}</x-ui.alert>
    @endif

    <x-ui.card class="mb-4">
        <form method="get" action="{{ route('app.academic.education_levels.index') }}" class="flex flex-wrap items-end gap-3">
            <x-ui.field :label="__('academic::screens.common.institution')" for="levels_institution">
                <select id="levels_institution" name="institution" class="min-h-11 rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                    @foreach ($institutions as $institution)
                        <option value="{{ $institution->uuid }}" @selected($selectedInstitution?->uuid === $institution->uuid)>
                            {{ app()->getLocale() === 'ur' && $institution->name_ur ? $institution->name_ur : $institution->name }}
                        </option>
                    @endforeach
                </select>
            </x-ui.field>
            <x-ui.button type="submit" variant="secondary" icon="filter">
                {{ __('academic::screens.common.apply_filters') }}
            </x-ui.button>
        </form>
    </x-ui.card>

    @if ($levels->isEmpty())
        <x-ui.empty-state
            :title="__('academic::screens.levels.empty_title')"
            :body="__('academic::screens.levels.empty_body')"
        />
    @else
        <x-ui.table :caption="__('academic::screens.levels.title')">
            <x-slot:head>
                <tr>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.levels.order') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.common.code') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.common.name_en') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.common.name_ur') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.common.track') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.levels.stage') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.levels.board_exam') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.common.status') }}</th>
                    <th scope="col" class="px-4 py-3 text-end">{{ __('ui.actions') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($levels as $level)
                @php
                    $trackTone = match ($level->track->value) {
                        'cambridge' => 'info',
                        'national' => 'primary',
                        default => 'neutral',
                    };
                @endphp
                <tr>
                    <td class="px-4 py-3">
                        <div class="inline-flex items-center gap-1">
                            <bdi dir="ltr" class="w-6 text-sm font-medium text-ink">{{ $level->display_order }}</bdi>
                            @can('update', $level)
                                <form method="post" action="{{ route('app.academic.education_levels.move', $level) }}">
                                    @csrf
                                    <input type="hidden" name="direction" value="up">
                                    <x-ui.button type="submit" variant="ghost" size="sm" :aria-label="__('academic::screens.levels.move_up')" icon="arrow-up" :disabled="$loop->first" />
                                </form>
                                <form method="post" action="{{ route('app.academic.education_levels.move', $level) }}">
                                    @csrf
                                    <input type="hidden" name="direction" value="down">
                                    <x-ui.button type="submit" variant="ghost" size="sm" :aria-label="__('academic::screens.levels.move_down')" icon="arrow-down" :disabled="$loop->last" />
                                </form>
                            @endcan
                        </div>
                    </td>
                    <td class="px-4 py-3 font-medium text-ink"><bdi dir="ltr">{{ $level->code }}</bdi></td>
                    <td class="px-4 py-3 text-ink">{{ $level->name }}</td>
                    <td class="px-4 py-3 text-ink" dir="rtl">{{ $level->name_ur }}</td>
                    <td class="px-4 py-3"><x-ui.badge :tone="$trackTone">{{ $level->track->label() }}</x-ui.badge></td>
                    <td class="px-4 py-3 text-sm text-ink-muted">{{ $level->stage->label() }}</td>
                    <td class="px-4 py-3">
                        @if ($level->is_external_exam_level)
                            <x-ui.badge tone="warning">{{ __('academic::screens.levels.board_yes') }}</x-ui.badge>
                        @elseif ($level->has_board_assessment)
                            <x-ui.badge tone="info">{{ __('academic::screens.levels.board_optional') }}</x-ui.badge>
                        @else
                            <span class="text-sm text-ink-subtle">{{ __('ui.no') }}</span>
                        @endif
                    </td>
                    <td class="px-4 py-3">
                        <x-ui.status-pill :status="$level->is_active ? 'active' : 'inactive'" />
                    </td>
                    <td class="px-4 py-3 text-end whitespace-nowrap">
                        @can('delete', $level)
                            @if ($level->is_active)
                                <form method="post" action="{{ route('app.academic.education_levels.deactivate', $level) }}">
                                    @csrf
                                    <x-ui.button type="submit" variant="secondary" size="sm" class="whitespace-nowrap">
                                        {{ __('academic::screens.common.deactivate') }}
                                    </x-ui.button>
                                </form>
                            @endif
                        @endcan
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <div class="mt-4">{{ $levels->links() }}</div>
    @endif

    @can('create', \Modules\Academic\Models\EducationLevel::class)
        @if ($selectedInstitution)
            <x-ui.card class="mt-6">
                <h2 class="mb-3 text-base font-semibold text-ink">{{ __('academic::screens.levels.add_heading') }}</h2>
                <form method="post" action="{{ route('app.academic.education_levels.store') }}" class="grid gap-4 md:grid-cols-4">
                    @csrf
                    <input type="hidden" name="institution_uuid" value="{{ $selectedInstitution->uuid }}">
                    <x-ui.field :label="__('academic::screens.common.code')" for="new_level_code" :required="true">
                        <x-ui.input id="new_level_code" name="code" required maxlength="10" dir="ltr" />
                    </x-ui.field>
                    <x-ui.field :label="__('academic::screens.common.name_en')" for="new_level_name" :required="true">
                        <x-ui.input id="new_level_name" name="name" required maxlength="100" />
                    </x-ui.field>
                    <x-ui.field :label="__('academic::screens.common.name_ur')" for="new_level_name_ur" :required="true">
                        <x-ui.input id="new_level_name_ur" name="name_ur" required maxlength="100" dir="rtl" />
                    </x-ui.field>
                    <x-ui.field :label="__('academic::screens.levels.order')" for="new_level_order" :required="true">
                        <x-ui.input id="new_level_order" name="display_order" type="number" min="1" max="999" required value="99" />
                    </x-ui.field>
                    <x-ui.field :label="__('academic::screens.levels.stage')" for="new_level_stage" :required="true">
                        <select id="new_level_stage" name="stage" required class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                            @foreach ($stages as $stage)
                                <option value="{{ $stage->value }}">{{ $stage->label() }}</option>
                            @endforeach
                        </select>
                    </x-ui.field>
                    <x-ui.field :label="__('academic::screens.common.track')" for="new_level_track" :required="true">
                        <select id="new_level_track" name="track" required class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                            @foreach ($tracks as $track)
                                <option value="{{ $track->value }}">{{ $track->label() }}</option>
                            @endforeach
                        </select>
                    </x-ui.field>
                    <label class="flex items-center gap-2 pt-6 text-sm text-ink">
                        <input type="checkbox" name="is_external_exam_level" value="1">
                        <span>{{ __('academic::screens.levels.board_exam') }}</span>
                    </label>
                    <div class="flex items-end">
                        <x-ui.button type="submit" variant="primary" icon="plus">
                            {{ __('academic::screens.levels.add_action') }}
                        </x-ui.button>
                    </div>
                </form>
            </x-ui.card>
        @endif
    @endcan

    <section class="mt-8">
        <h2 class="mb-3 text-base font-semibold text-ink">{{ __('academic::screens.progressions.heading') }}</h2>
        @if ($progressions->isEmpty())
            <x-ui.empty-state :title="__('academic::screens.progressions.empty_title')" :body="__('academic::screens.progressions.empty_body')" />
        @else
            <x-ui.table :caption="__('academic::screens.progressions.heading')">
                <x-slot:head>
                    <tr>
                        <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.progressions.from') }}</th>
                        <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.progressions.to') }}</th>
                        <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.common.track') }}</th>
                        <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.progressions.default') }}</th>
                        <th scope="col" class="px-4 py-3 text-end">{{ __('ui.actions') }}</th>
                    </tr>
                </x-slot:head>
                @foreach ($progressions as $progression)
                    <tr>
                        <td class="px-4 py-3 text-ink">{{ $progression->fromLevel?->displayName() }}</td>
                        <td class="px-4 py-3 text-ink">
                            {{ $progression->toLevel?->displayName() }}
                            @if ($progression->fromLevel && $progression->toLevel && $progression->fromLevel->institution_id !== $progression->toLevel->institution_id)
                                <x-ui.badge tone="info" class="ms-2">{{ __('academic::screens.progressions.cross_institution') }}</x-ui.badge>
                            @endif
                        </td>
                        <td class="px-4 py-3"><x-ui.badge tone="neutral">{{ $progression->track->label() }}</x-ui.badge></td>
                        <td class="px-4 py-3">
                            @if ($progression->is_default)
                                <x-ui.badge tone="success">{{ __('academic::screens.progressions.default_badge') }}</x-ui.badge>
                            @else
                                <span class="text-sm text-ink-subtle">{{ __('ui.no') }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-end">
                            @can('delete', $progression->fromLevel)
                                <form method="post" action="{{ route('app.academic.education_levels.progressions.destroy') }}">
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="from_level_uuid" value="{{ $progression->fromLevel?->uuid }}">
                                    <input type="hidden" name="to_level_uuid" value="{{ $progression->toLevel?->uuid }}">
                                    <x-ui.button type="submit" variant="ghost" size="sm">
                                        {{ __('academic::screens.common.delete') }}
                                    </x-ui.button>
                                </form>
                            @endcan
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
        @endif

        @can('create', \Modules\Academic\Models\EducationLevel::class)
            @if ($allLevels->count() >= 2)
                <x-ui.card class="mt-4">
                    <form method="post" action="{{ route('app.academic.education_levels.progressions.store') }}" class="grid gap-4 md:grid-cols-5">
                        @csrf
                        <x-ui.field :label="__('academic::screens.progressions.from')" for="prog_from" :required="true">
                            <select id="prog_from" name="from_level_uuid" required class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                                @foreach ($allLevels as $lvl)
                                    <option value="{{ $lvl->uuid }}">{{ $lvl->displayName() }} ({{ $lvl->code }})</option>
                                @endforeach
                            </select>
                        </x-ui.field>
                        <x-ui.field :label="__('academic::screens.progressions.to')" for="prog_to" :required="true">
                            <select id="prog_to" name="to_level_uuid" required class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                                @foreach ($allLevels as $lvl)
                                    <option value="{{ $lvl->uuid }}">{{ $lvl->displayName() }} ({{ $lvl->code }})</option>
                                @endforeach
                            </select>
                        </x-ui.field>
                        <x-ui.field :label="__('academic::screens.common.track')" for="prog_track" :required="true">
                            <select id="prog_track" name="track" required class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                                @foreach ($tracks as $track)
                                    <option value="{{ $track->value }}">{{ $track->label() }}</option>
                                @endforeach
                            </select>
                        </x-ui.field>
                        <label class="flex items-center gap-2 pt-6 text-sm text-ink">
                            <input type="checkbox" name="is_default" value="1">
                            <span>{{ __('academic::screens.progressions.default') }}</span>
                        </label>
                        <div class="flex items-end">
                            <x-ui.button type="submit" variant="secondary" icon="plus">
                                {{ __('academic::screens.progressions.add_action') }}
                            </x-ui.button>
                        </div>
                    </form>
                </x-ui.card>
            @endif
        @endcan
    </section>
@endcomponent
