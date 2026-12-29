@component('layouts.app', ['title' => $academicClass->displayName()])
    @if ($session)
        <x-slot:banner>
            <x-academic.session-banner :session="$session" :force="true" />
        </x-slot:banner>
    @endif

    <x-ui.page-header
        :title="$academicClass->displayName()"
        :subtitle="($session ? $session->name.' · ' : '').($academicClass->educationLevel?->displayName() ?? '').' · '.($academicClass->studyGroup?->displayName() ?? '')"
    >
        <x-slot:actions>
            <x-ui.button :href="route('app.academic.classes.index', $session ? ['session' => $session->uuid] : [])" variant="secondary">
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

    <x-ui.card class="mb-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <x-ui.status-pill :status="$academicClass->is_active ? 'active' : 'inactive'" />
                @if ($branch)
                    <x-ui.badge tone="neutral">{{ $branch->name }}</x-ui.badge>
                @endif
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if ($canEdit)
                    @can('delete', $academicClass)
                        @if ($academicClass->is_active)
                            <x-ui.confirm-dialog
                                :level="2"
                                :title="__('academic::screens.classes.deactivate_confirm_title')"
                                :description="__('academic::screens.classes.deactivate_confirm_body', [
                                    'name' => $academicClass->displayName(),
                                    'sections' => $activeSectionsCount,
                                    'groups' => $activeTeachingGroupsCount,
                                ])"
                                :confirmLabel="__('academic::screens.common.deactivate')"
                                :action="route('app.academic.classes.deactivate', $academicClass)"
                                method="POST"
                            >
                                <x-slot:trigger>
                                    <x-ui.button type="button" variant="danger" size="sm">
                                        {{ __('academic::screens.common.deactivate') }}
                                    </x-ui.button>
                                </x-slot:trigger>
                            </x-ui.confirm-dialog>
                        @elseif ($canCreate)
                            <form method="post" action="{{ route('app.academic.classes.reactivate', $academicClass) }}">
                                @csrf
                                <x-ui.button type="submit" variant="secondary" size="sm">
                                    {{ __('academic::screens.common.reactivate') }}
                                </x-ui.button>
                            </form>
                        @endif
                    @endcan
                @endif
            </div>
        </div>

        @can('update', $academicClass)
            @if ($canEdit)
                <form method="post" action="{{ route('app.academic.classes.update', $academicClass) }}" class="mt-4 grid gap-3 border-t border-border pt-4 md:grid-cols-3">
                    @csrf
                    @method('PUT')
                    <x-ui.field :label="__('academic::screens.common.name_en')" for="cls_name_en" :required="true">
                        <x-ui.input id="cls_name_en" name="name" :value="$academicClass->name" maxlength="100" required />
                    </x-ui.field>
                    <x-ui.field :label="__('academic::screens.common.name_ur')" for="cls_name_ur" :required="true">
                        <x-ui.input id="cls_name_ur" name="name_ur" :value="$academicClass->name_ur" maxlength="100" dir="rtl" required />
                    </x-ui.field>
                    <div class="flex items-end">
                        <x-ui.button type="submit" variant="secondary">{{ __('academic::screens.common.save_changes') }}</x-ui.button>
                    </div>
                </form>
            @endif
        @endcan
    </x-ui.card>

    <nav class="mb-4 flex flex-wrap gap-2 border-b border-border" aria-label="{{ __('academic::screens.classes.tabs_label') }}">
        <a
            href="{{ route('app.academic.classes.show', ['academicClass' => $academicClass, 'tab' => 'sections']) }}"
            class="border-b-2 px-4 py-2.5 text-sm font-medium {{ $activeTab === 'sections' ? 'border-primary text-primary-text' : 'border-transparent text-ink-muted hover:text-ink' }}"
        >
            {{ __('academic::screens.sections.title') }} (<bdi dir="ltr">{{ $sections->count() }}</bdi>)
        </a>
        @if ($canViewSubjects)
            <a
                href="{{ route('app.academic.classes.show', ['academicClass' => $academicClass, 'tab' => 'subjects']) }}"
                class="border-b-2 px-4 py-2.5 text-sm font-medium {{ $activeTab === 'subjects' ? 'border-primary text-primary-text' : 'border-transparent text-ink-muted hover:text-ink' }}"
            >
                {{ __('academic::screens.class_subjects.title') }} (<bdi dir="ltr">{{ $classSubjects->count() }}</bdi>)
            </a>
        @endif
        @if ($canViewTeachingGroups)
            <a
                href="{{ route('app.academic.classes.show', ['academicClass' => $academicClass, 'tab' => 'teaching_groups']) }}"
                class="border-b-2 px-4 py-2.5 text-sm font-medium {{ $activeTab === 'teaching_groups' ? 'border-primary text-primary-text' : 'border-transparent text-ink-muted hover:text-ink' }}"
            >
                {{ __('academic::screens.teaching_groups.title') }} (<bdi dir="ltr">{{ $teachingGroups->count() }}</bdi>)
            </a>
        @endif
    </nav>

    @if ($activeTab === 'sections')
        @if ($sections->isEmpty())
            <x-ui.empty-state :title="__('academic::screens.sections.empty_title')" :body="__('academic::screens.sections.empty_body')" class="mb-4" />
        @else
            <x-ui.table :caption="__('academic::screens.sections.title')" class="mb-6">
                <x-slot:head>
                    <tr>
                        <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.sections.name') }}</th>
                        <th scope="col" class="px-4 py-3 text-end">{{ __('academic::screens.sections.capacity') }}</th>
                        <th scope="col" class="px-4 py-3 text-end">{{ __('academic::screens.classes.strength') }}</th>
                        <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.sections.shift') }}</th>
                        <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.sections.wing') }}</th>
                        <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.sections.room') }}</th>
                        <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.common.status') }}</th>
                        <th scope="col" class="px-4 py-3 text-end">{{ __('ui.actions') }}</th>
                    </tr>
                </x-slot:head>
                @foreach ($sections as $section)
                    <tr>
                        <td class="px-4 py-3 font-medium text-ink">{{ $section->name }}</td>
                        <td class="px-4 py-3 text-end"><bdi dir="ltr">{{ $section->capacity }}</bdi></td>
                        <td class="px-4 py-3 text-end"><bdi dir="ltr">{{ $sectionStrengths[$section->id] ?? 0 }}</bdi></td>
                        <td class="px-4 py-3 text-ink-muted">{{ $section->shift?->name ?? '—' }}</td>
                        <td class="px-4 py-3 text-ink-muted">{{ $section->wing?->label() ?? '—' }}</td>
                        <td class="px-4 py-3 text-ink-muted"><bdi dir="ltr">{{ $section->room?->code ?? '—' }}</bdi></td>
                        <td class="px-4 py-3"><x-ui.status-pill :status="$section->is_active ? 'active' : 'inactive'" /></td>
                        <td class="px-4 py-3 text-end">
                            @can('delete', $section)
                                @if ($canEdit && $section->is_active)
                                    <form method="post" action="{{ route('app.academic.sections.deactivate', $section) }}">
                                        @csrf
                                        <x-ui.button type="submit" variant="ghost" size="sm">{{ __('academic::screens.common.deactivate') }}</x-ui.button>
                                    </form>
                                @elseif ($canCreate && ! $section->is_active && $academicClass->is_active)
                                    <form method="post" action="{{ route('app.academic.sections.reactivate', $section) }}">
                                        @csrf
                                        <x-ui.button type="submit" variant="secondary" size="sm">{{ __('academic::screens.common.reactivate') }}</x-ui.button>
                                    </form>
                                @endif
                            @endcan
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
        @endif

        @can('create', [\Modules\Academic\Models\Section::class, $academicClass])
            @if ($canCreate && $academicClass->is_active)
                <x-ui.card class="max-w-3xl">
                    <h2 class="mb-4 text-base font-semibold text-ink">{{ __('academic::screens.sections.add_heading') }}</h2>
                    <form method="post" action="{{ route('app.academic.sections.store', $academicClass) }}" class="grid gap-4 md:grid-cols-2">
                        @csrf
                        <x-ui.field :label="__('academic::screens.sections.name')" for="sec_name" :required="true">
                            <x-ui.input id="sec_name" name="name" maxlength="30" required />
                        </x-ui.field>
                        <x-ui.field :label="__('academic::screens.sections.capacity')" for="sec_capacity" :required="true">
                            <x-ui.input id="sec_capacity" name="capacity" type="number" min="1" max="65535" value="40" required />
                        </x-ui.field>
                        @if ($shifts->isNotEmpty())
                            <x-ui.field :label="__('academic::screens.sections.shift')" for="sec_shift">
                                <select id="sec_shift" name="shift_uuid" class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                                    @if ($shifts->count() > 1)
                                        <option value="">{{ __('academic::screens.common.select_option') }}</option>
                                    @endif
                                    @foreach ($shifts as $shift)
                                        <option value="{{ $shift->uuid }}">{{ $shift->name }}</option>
                                    @endforeach
                                </select>
                            </x-ui.field>
                        @endif
                        @if (count($availableWings) > 1)
                            <x-ui.field :label="__('academic::screens.sections.wing')" for="sec_wing" :required="true">
                                <select id="sec_wing" name="wing" required class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                                    @foreach ($availableWings as $wing)
                                        <option value="{{ $wing->value }}">{{ $wing->label() }}</option>
                                    @endforeach
                                </select>
                            </x-ui.field>
                        @endif
                        <x-ui.field :label="__('academic::screens.sections.room')" for="sec_room">
                            <select id="sec_room" name="room_uuid" class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                                <option value="">{{ __('academic::screens.common.none') }}</option>
                                @foreach ($rooms as $room)
                                    <option value="{{ $room->uuid }}">{{ $room->code }} — {{ $room->name }}</option>
                                @endforeach
                            </select>
                        </x-ui.field>
                        <div class="md:col-span-2 flex justify-end">
                            <x-ui.button type="submit" variant="primary" icon="plus">{{ __('academic::screens.sections.add_action') }}</x-ui.button>
                        </div>
                    </form>
                </x-ui.card>
            @endif
        @endcan
    @elseif ($activeTab === 'subjects' && $canViewSubjects)
        <div class="mb-4 flex justify-end">
            @can('update', [\Modules\Academic\Models\ClassSubject::class, $academicClass])
                <x-ui.button :href="route('app.academic.class_subjects.edit', $academicClass)" variant="secondary">
                    {{ __('academic::screens.class_subjects.manage_action') }}
                </x-ui.button>
            @endcan
        </div>
        @if ($classSubjects->isEmpty())
            <x-ui.empty-state :title="__('academic::screens.class_subjects.empty_title')" :body="__('academic::screens.class_subjects.empty_body')" />
        @else
            <x-ui.table :caption="__('academic::screens.class_subjects.title')">
                <x-slot:head>
                    <tr>
                        <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.subjects.title') }}</th>
                        <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.class_subjects.requirement') }}</th>
                        <th scope="col" class="px-4 py-3 text-end">{{ __('academic::screens.class_subjects.periods_per_week') }}</th>
                        <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.subjects.components') }}</th>
                        <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.class_subjects.bucket') }}</th>
                    </tr>
                </x-slot:head>
                @foreach ($classSubjects as $cs)
                    @php
                        $compText = collect($cs->components)->map(static fn (array $c): string => ($c['code'] ?? '').':'.($c['max'] ?? ''))->implode(', ');
                    @endphp
                    <tr>
                        <td class="px-4 py-3 font-medium text-ink">{{ $cs->subject?->displayName() }}</td>
                        <td class="px-4 py-3 text-ink-muted">{{ $cs->requirement->label() }}</td>
                        <td class="px-4 py-3 text-end"><bdi dir="ltr">{{ $cs->periods_per_week }}</bdi></td>
                        <td class="px-4 py-3 text-ink-muted"><bdi dir="ltr">{{ $compText }}</bdi></td>
                        <td class="px-4 py-3 text-ink-muted">{{ $cs->elective_bucket ?? '—' }}</td>
                    </tr>
                @endforeach
            </x-ui.table>
        @endif
    @elseif ($activeTab === 'teaching_groups' && $canViewTeachingGroups)
        @if ($teachingGroups->isEmpty())
            <x-ui.empty-state :title="__('academic::screens.teaching_groups.empty_title')" :body="__('academic::screens.teaching_groups.empty_body')" class="mb-4" />
        @else
            <x-ui.table :caption="__('academic::screens.teaching_groups.title')" class="mb-6">
                <x-slot:head>
                    <tr>
                        <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.teaching_groups.name') }}</th>
                        <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.subjects.title') }}</th>
                        <th scope="col" class="px-4 py-3 text-end">{{ __('academic::screens.sections.capacity') }}</th>
                        <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.sections.room') }}</th>
                        <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.common.status') }}</th>
                    </tr>
                </x-slot:head>
                @foreach ($teachingGroups as $tg)
                    <tr>
                        <td class="px-4 py-3 font-medium text-ink">
                            <a href="{{ route('app.academic.teaching_groups.show', $tg) }}" class="text-primary-text underline-offset-2 hover:underline">
                                {{ $tg->name }}
                            </a>
                        </td>
                        <td class="px-4 py-3 text-ink-muted">{{ $tg->subject?->displayName() }}</td>
                        <td class="px-4 py-3 text-end"><bdi dir="ltr">{{ $tg->capacity ?? '—' }}</bdi></td>
                        <td class="px-4 py-3 text-ink-muted"><bdi dir="ltr">{{ $tg->room?->code ?? '—' }}</bdi></td>
                        <td class="px-4 py-3"><x-ui.status-pill :status="$tg->is_active ? 'active' : 'inactive'" /></td>
                    </tr>
                @endforeach
            </x-ui.table>
        @endif

        @can('create', [\Modules\Academic\Models\TeachingGroup::class, $academicClass])
            @if ($canCreate && $academicClass->is_active && $classSubjects->isNotEmpty())
                <x-ui.card class="max-w-3xl">
                    <h2 class="mb-4 text-base font-semibold text-ink">{{ __('academic::screens.teaching_groups.add_heading') }}</h2>
                    <form method="post" action="{{ route('app.academic.teaching_groups.store', $academicClass) }}" class="grid gap-4 md:grid-cols-2">
                        @csrf
                        <x-ui.field :label="__('academic::screens.teaching_groups.name')" for="tg_name" :required="true">
                            <x-ui.input id="tg_name" name="name" maxlength="60" required />
                        </x-ui.field>
                        <x-ui.field :label="__('academic::screens.subjects.title')" for="tg_subject" :required="true">
                            <select id="tg_subject" name="subject_uuid" required class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                                @foreach ($classSubjects as $cs)
                                    @if ($cs->subject)
                                        <option value="{{ $cs->subject->uuid }}">{{ $cs->subject->displayName() }}</option>
                                    @endif
                                @endforeach
                            </select>
                        </x-ui.field>
                        <x-ui.field :label="__('academic::screens.sections.capacity')" for="tg_capacity">
                            <x-ui.input id="tg_capacity" name="capacity" type="number" min="1" max="65535" />
                        </x-ui.field>
                        <x-ui.field :label="__('academic::screens.sections.room')" for="tg_room">
                            <select id="tg_room" name="room_uuid" class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                                <option value="">{{ __('academic::screens.common.none') }}</option>
                                @foreach ($rooms as $room)
                                    <option value="{{ $room->uuid }}">{{ $room->code }} — {{ $room->name }}</option>
                                @endforeach
                            </select>
                        </x-ui.field>
                        <div class="md:col-span-2 flex justify-end">
                            <x-ui.button type="submit" variant="primary" icon="plus">{{ __('academic::screens.teaching_groups.add_action') }}</x-ui.button>
                        </div>
                    </form>
                </x-ui.card>
            @endif
        @endcan
    @endif
@endcomponent
