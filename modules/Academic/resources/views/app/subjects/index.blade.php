@component('layouts.app', ['title' => __('academic::screens.subjects.title')])
    <x-ui.page-header
        :title="__('academic::screens.subjects.title')"
        :subtitle="__('academic::screens.subjects.subtitle')"
    >
        <x-slot:actions>
            @can('importSubjects', \Modules\Academic\Models\Subject::class)
                <x-ui.button
                    :href="route('app.import_export.import_jobs.create', ['type' => 'subjects'])"
                    variant="secondary"
                    icon="upload"
                >
                    {{ __('academic::screens.subjects.import_action') }}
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
        <form method="get" action="{{ route('app.academic.subjects.index') }}" class="flex flex-wrap items-end gap-3">
            <x-ui.field :label="__('academic::screens.common.institution')" for="subjects_institution">
                <select id="subjects_institution" name="institution" class="min-h-11 rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                    @foreach ($institutions as $institution)
                        <option value="{{ $institution->uuid }}" @selected($selectedInstitution?->uuid === $institution->uuid)>
                            {{ app()->getLocale() === 'ur' && $institution->name_ur ? $institution->name_ur : $institution->name }}
                        </option>
                    @endforeach
                </select>
            </x-ui.field>

            <x-ui.field :label="__('academic::screens.subjects.type')" for="subjects_type">
                <select id="subjects_type" name="type" class="min-h-11 rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                    <option value="">{{ __('academic::screens.subjects.all_types') }}</option>
                    @foreach ($types as $type)
                        <option value="{{ $type->value }}" @selected($typeFilter === $type)>
                            {{ $type->label() }}
                        </option>
                    @endforeach
                </select>
            </x-ui.field>

            <x-ui.field :label="__('ui.search')" for="subjects_search">
                <x-ui.input id="subjects_search" name="search" :value="$search" maxlength="100" />
            </x-ui.field>

            <div class="flex flex-wrap items-center gap-2">
                <x-ui.button type="submit" variant="secondary" icon="search">
                    {{ __('academic::screens.common.apply_filters') }}
                </x-ui.button>
                <x-ui.button :href="route('app.academic.subjects.index')" variant="ghost">
                    {{ __('ui.clear_filters') }}
                </x-ui.button>
            </div>
        </form>
    </x-ui.card>

    @if ($subjects->isEmpty())
        <x-ui.empty-state
            :title="__('academic::screens.subjects.empty_title')"
            :body="__('academic::screens.subjects.empty_body')"
        />
    @else
        <x-ui.table :caption="__('academic::screens.subjects.title')">
            <x-slot:head>
                <tr>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.common.code') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.common.name_en') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.common.name_ur') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.subjects.type') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.subjects.components') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.subjects.board') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.common.status') }}</th>
                    <th scope="col" class="px-4 py-3 text-end">{{ __('ui.actions') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($subjects as $subject)
                <tr>
                    <td class="px-4 py-3 font-medium text-ink"><bdi dir="ltr">{{ $subject->code }}</bdi></td>
                    <td class="px-4 py-3 text-ink">{{ $subject->name }}</td>
                    <td class="px-4 py-3 text-ink" dir="rtl">{{ $subject->name_ur }}</td>
                    <td class="px-4 py-3 text-sm text-ink-muted">{{ $subject->type->label() }}</td>
                    <td class="px-4 py-3">
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($subject->default_components as $part)
                                <x-ui.badge tone="neutral">
                                    <bdi dir="ltr">{{ $part['code'] }} {{ $part['max'] }}</bdi>
                                </x-ui.badge>
                            @endforeach
                        </div>
                    </td>
                    <td class="px-4 py-3 text-sm text-ink-muted">
                        {{ $subject->is_board_subject ? __('ui.yes') : __('ui.no') }}
                    </td>
                    <td class="px-4 py-3">
                        <x-ui.status-pill :status="$subject->is_active ? 'active' : 'inactive'" />
                    </td>
                    <td class="px-4 py-3 text-end whitespace-nowrap">
                        @can('delete', $subject)
                            @if ($subject->is_active)
                                <form method="post" action="{{ route('app.academic.subjects.deactivate', $subject) }}">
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
        <div class="mt-4">{{ $subjects->links() }}</div>
    @endif

    @can('create', \Modules\Academic\Models\Subject::class)
        @if ($selectedInstitution)
            <x-ui.card class="mt-6">
                <h2 class="mb-3 text-base font-semibold text-ink">{{ __('academic::screens.subjects.add_heading') }}</h2>
                <form method="post" action="{{ route('app.academic.subjects.store') }}" class="grid gap-4 md:grid-cols-3">
                    @csrf
                    <input type="hidden" name="institution_uuid" value="{{ $selectedInstitution->uuid }}">
                    <x-ui.field :label="__('academic::screens.common.code')" for="new_sub_code" :required="true">
                        <x-ui.input id="new_sub_code" name="code" required maxlength="20" dir="ltr" />
                    </x-ui.field>
                    <x-ui.field :label="__('academic::screens.common.name_en')" for="new_sub_name" :required="true">
                        <x-ui.input id="new_sub_name" name="name" required maxlength="100" />
                    </x-ui.field>
                    <x-ui.field :label="__('academic::screens.common.name_ur')" for="new_sub_name_ur" :required="true">
                        <x-ui.input id="new_sub_name_ur" name="name_ur" required maxlength="100" dir="rtl" />
                    </x-ui.field>
                    <x-ui.field :label="__('academic::screens.subjects.type')" for="new_sub_type" :required="true">
                        <select id="new_sub_type" name="type" required class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                            @foreach ($types as $type)
                                <option value="{{ $type->value }}">{{ $type->label() }}</option>
                            @endforeach
                        </select>
                    </x-ui.field>
                    <x-ui.field :label="__('academic::screens.subjects.components_input')" for="new_sub_components" :required="true">
                        <x-ui.input id="new_sub_components" name="components_input" required value="TH:100" dir="ltr" />
                    </x-ui.field>
                    <x-ui.field :label="__('academic::screens.subjects.department')" for="new_sub_dept">
                        <select id="new_sub_dept" name="department_uuid" class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                            <option value="">{{ __('ui.not_set') }}</option>
                            @foreach ($departments as $department)
                                <option value="{{ $department->uuid }}">{{ app()->getLocale() === 'ur' && $department->name_ur ? $department->name_ur : $department->name }}</option>
                            @endforeach
                        </select>
                    </x-ui.field>
                    <label class="flex items-center gap-2 text-sm text-ink">
                        <input type="checkbox" name="is_board_subject" value="1" checked>
                        <span>{{ __('academic::screens.subjects.board') }}</span>
                    </label>
                    <div class="md:col-span-2 flex items-end justify-end">
                        <x-ui.button type="submit" variant="primary" icon="plus">
                            {{ __('academic::screens.subjects.add_action') }}
                        </x-ui.button>
                    </div>
                </form>
            </x-ui.card>
        @endif
    @endcan
@endcomponent
