@component('layouts.app', ['title' => __('academic::screens.groups.title')])
    <x-ui.page-header
        :title="__('academic::screens.groups.title')"
        :subtitle="__('academic::screens.groups.subtitle')"
    >
        <x-slot:actions>
            <x-ui.button
                :href="route('app.academic.education_levels.index', $selectedInstitution ? ['institution' => $selectedInstitution->uuid] : [])"
                variant="secondary"
                icon="graduation-cap"
            >
                {{ __('academic::screens.levels.title') }}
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
        <form method="get" action="{{ route('app.academic.study_groups.index') }}" class="flex flex-wrap items-end gap-3">
            <x-ui.field :label="__('academic::screens.common.institution')" for="groups_institution">
                <select id="groups_institution" name="institution" class="min-h-11 rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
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

    <div class="grid gap-6 lg:grid-cols-12">
        <div class="space-y-4 lg:col-span-4">
            <x-ui.card>
                <h2 class="mb-3 text-base font-semibold text-ink">{{ __('academic::screens.groups.list_heading') }}</h2>
                @if ($groups->isEmpty())
                    <x-ui.empty-state :title="__('academic::screens.groups.empty_title')" :body="__('academic::screens.groups.empty_body')" />
                @else
                    <ul class="space-y-2">
                        @foreach ($groups as $group)
                            @php
                                $isCurrent = $selectedGroup && $selectedGroup->uuid === $group->uuid;
                            @endphp
                            <li>
                                <a
                                    href="{{ route('app.academic.study_groups.index', ['institution' => $selectedInstitution?->uuid, 'group' => $group->uuid]) }}"
                                    class="flex items-center justify-between gap-2 rounded-md border px-3 py-2.5 text-sm transition {{ $isCurrent ? 'border-primary bg-primary-tint text-primary-on-tint font-semibold' : 'border-border bg-surface text-ink hover:bg-surface-muted' }}"
                                >
                                    <span class="min-w-0">
                                        <span class="block truncate">{{ $group->displayName() }}</span>
                                        <span class="text-xs text-ink-subtle"><bdi dir="ltr">{{ $group->code }}</bdi> · {{ $group->track->label() }}</span>
                                    </span>
                                    <span class="flex shrink-0 items-center gap-1">
                                        @if ($group->is_system)
                                            <x-ui.badge tone="secondary">{{ __('academic::screens.groups.system_badge') }}</x-ui.badge>
                                        @endif
                                        @if (! $group->is_active)
                                            <x-ui.badge tone="neutral">{{ __('ui.statuses.inactive') }}</x-ui.badge>
                                        @endif
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                    <div class="mt-4">{{ $groups->links() }}</div>
                @endif
            </x-ui.card>

            @if ($canCreateInSelected && $selectedInstitution)
                <x-ui.card>
                        <h3 class="mb-3 text-sm font-semibold text-ink">{{ __('academic::screens.groups.add_heading') }}</h3>
                        <form method="post" action="{{ route('app.academic.study_groups.store') }}" class="space-y-3">
                            @csrf
                            <input type="hidden" name="institution_uuid" value="{{ $selectedInstitution->uuid }}">
                            <x-ui.field :label="__('academic::screens.common.code')" for="new_group_code" :required="true">
                                <x-ui.input id="new_group_code" name="code" required maxlength="20" dir="ltr" />
                            </x-ui.field>
                            <x-ui.field :label="__('academic::screens.common.name_en')" for="new_group_name" :required="true">
                                <x-ui.input id="new_group_name" name="name" required maxlength="100" />
                            </x-ui.field>
                            <x-ui.field :label="__('academic::screens.common.name_ur')" for="new_group_name_ur" :required="true">
                                <x-ui.input id="new_group_name_ur" name="name_ur" required maxlength="100" dir="rtl" />
                            </x-ui.field>
                            <x-ui.field :label="__('academic::screens.groups.short_name_en')" for="new_group_short_name">
                                <x-ui.input id="new_group_short_name" name="short_name" maxlength="60" />
                            </x-ui.field>
                            <x-ui.field :label="__('academic::screens.groups.short_name_ur')" for="new_group_short_name_ur">
                                <x-ui.input id="new_group_short_name_ur" name="short_name_ur" maxlength="60" dir="rtl" />
                            </x-ui.field>
                            <x-ui.field :label="__('academic::screens.common.track')" for="new_group_track" :required="true">
                                <select id="new_group_track" name="track" required class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                                    @foreach ($tracks as $track)
                                        <option value="{{ $track->value }}">{{ $track->label() }}</option>
                                    @endforeach
                                </select>
                            </x-ui.field>
                            <x-ui.button type="submit" variant="primary" icon="plus">
                                {{ __('academic::screens.groups.add_action') }}
                            </x-ui.button>
                    </form>
                </x-ui.card>
            @endif
        </div>

        <div class="space-y-4 lg:col-span-8">
            @if ($selectedGroup)
                <x-ui.card>
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 class="text-lg font-semibold text-ink">{{ $selectedGroup->displayName() }}</h2>
                            <p class="text-sm text-ink-muted">
                                <bdi dir="ltr">{{ $selectedGroup->code }}</bdi>
                                · {{ $selectedGroup->track->label() }}
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <x-ui.status-pill :status="$selectedGroup->is_active ? 'active' : 'inactive'" />
                            @can('delete', $selectedGroup)
                                @if (! $selectedGroup->is_system)
                                    <form method="post" action="{{ route('app.academic.study_groups.destroy', $selectedGroup) }}">
                                        @csrf
                                        @method('DELETE')
                                        <x-ui.button type="submit" variant="danger" size="sm">
                                            {{ __('academic::screens.common.delete') }}
                                        </x-ui.button>
                                    </form>
                                @endif
                            @endcan
                        </div>
                    </div>
                    @can('update', $selectedGroup)
                        <form method="post" action="{{ route('app.academic.study_groups.update', $selectedGroup) }}" class="mt-4 grid gap-3 border-t border-border pt-4 md:grid-cols-2">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="track" value="{{ $selectedGroup->track->value }}">
                            <input type="hidden" name="is_active" value="{{ $selectedGroup->is_active ? '1' : '0' }}">
                            <x-ui.field :label="__('academic::screens.common.name_en')" for="edit_group_name" :required="true">
                                <x-ui.input id="edit_group_name" name="name" :value="$selectedGroup->name" required maxlength="100" />
                            </x-ui.field>
                            <x-ui.field :label="__('academic::screens.common.name_ur')" for="edit_group_name_ur" :required="true">
                                <x-ui.input id="edit_group_name_ur" name="name_ur" :value="$selectedGroup->name_ur" required maxlength="100" dir="rtl" />
                            </x-ui.field>
                            <x-ui.field :label="__('academic::screens.groups.short_name_en')" for="edit_group_short_name">
                                <x-ui.input id="edit_group_short_name" name="short_name" :value="$selectedGroup->short_name" maxlength="60" />
                            </x-ui.field>
                            <x-ui.field :label="__('academic::screens.groups.short_name_ur')" for="edit_group_short_name_ur">
                                <x-ui.input id="edit_group_short_name_ur" name="short_name_ur" :value="$selectedGroup->short_name_ur" maxlength="60" dir="rtl" />
                            </x-ui.field>
                            <div class="md:col-span-2 flex justify-end">
                                <x-ui.button type="submit" variant="secondary" size="sm">
                                    {{ __('academic::screens.common.save_changes') }}
                                </x-ui.button>
                            </div>
                        </form>
                    @endcan
                </x-ui.card>

                @foreach ($attachedLevels as $level)
                    @php
                        $levelSubjects = $subjectsByLevel->get($level->id, collect());
                        $levelBuckets = $bucketsByLevel->get($level->id, collect());
                        $compulsory = $levelSubjects->filter(fn ($m) => $m->requirement->value === 'compulsory' && $m->alternative_set === null);
                        $altGroups = $levelSubjects->filter(fn ($m) => $m->alternative_set !== null)->groupBy('alternative_set');
                        $bucketSubjects = $levelSubjects->filter(fn ($m) => $m->elective_bucket !== null)->groupBy('elective_bucket');
                    @endphp
                    <x-ui.card class="space-y-8">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border pb-3">
                            <h3 class="text-base font-semibold text-ink">
                                {{ $level->displayName() }}
                                <span class="ms-1 text-xs font-normal text-ink-subtle"><bdi dir="ltr">({{ $level->code }})</bdi></span>
                            </h3>
                            <x-ui.badge tone="neutral">{{ $level->track->label() }}</x-ui.badge>
                        </div>

                        <div>
                            <h4 class="mb-3 text-sm font-semibold leading-loose text-ink">{{ __('academic::screens.groups.compulsory_heading') }}</h4>
                            @if ($compulsory->isEmpty())
                                <p class="text-sm text-ink-subtle">{{ __('academic::screens.groups.none_defined') }}</p>
                            @else
                                <div class="flex flex-wrap gap-2">
                                    @foreach ($compulsory as $mapping)
                                        <span class="inline-flex items-center gap-1.5 rounded-md border border-border bg-surface-muted px-2.5 py-1 text-sm text-ink">
                                            <span>{{ $mapping->subject?->displayName() }}</span>
                                            @if ($mapping->default_qualification)
                                                <x-ui.badge tone="info">{{ $mapping->default_qualification->label() }}</x-ui.badge>
                                            @endif
                                        </span>
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        @if ($altGroups->isNotEmpty())
                            <div class="pt-3">
                                <h4 class="mb-3 text-sm font-semibold leading-loose text-ink">{{ __('academic::screens.groups.alternatives_heading') }}</h4>
                                <div class="grid gap-3 md:grid-cols-2">
                                    @foreach ($altGroups as $setKey => $items)
                                        <div class="rounded-md border border-border bg-surface-muted p-3">
                                            <p class="mb-1 text-xs font-semibold text-ink-muted">
                                                {{ __('academic::screens.groups.alternative_sets.'.$setKey) !== 'academic::screens.groups.alternative_sets.'.$setKey
                                                    ? __('academic::screens.groups.alternative_sets.'.$setKey)
                                                    : $setKey }}
                                            </p>
                                            @if ($items->count() === 1)
                                                @php $only = $items->first(); @endphp
                                                <p class="text-sm text-ink">
                                                    {{ __('academic::screens.groups.subject_or_exempt', ['subject' => $only->subject?->displayName() ?? '']) }}
                                                </p>
                                            @else
                                                <p class="text-sm text-ink">
                                                    {{ $items->map(fn ($m) => $m->subject?->displayName() ?? '')->implode(' / ') }}
                                                </p>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        @if ($levelBuckets->isNotEmpty())
                            <div class="pt-3">
                                <h4 class="mb-3 text-sm font-semibold leading-loose text-ink">{{ __('academic::screens.groups.buckets_heading') }}</h4>
                                <div class="grid gap-3 md:grid-cols-2">
                                    @foreach ($levelBuckets as $bucket)
                                        @php
                                            $bSubjects = $bucketSubjects->get($bucket->bucket_code, collect());
                                            $ruleText = match (true) {
                                                $bucket->min_choices === $bucket->max_choices => __('academic::screens.groups.choose_exactly', ['count' => $bucket->min_choices]),
                                                $bucket->min_choices === 0 => __('academic::screens.groups.choose_optional', ['max' => $bucket->max_choices]),
                                                default => __('academic::screens.groups.choose_range', ['min' => $bucket->min_choices, 'max' => $bucket->max_choices]),
                                            };
                                            $hideEnglishBlockChip = app()->getLocale() === 'ur' && is_string($bucket->label_ur) && trim($bucket->label_ur) !== '';
                                        @endphp
                                        <div class="rounded-lg border border-border bg-surface p-3 shadow-xs">
                                            <div class="flex flex-wrap items-center justify-between gap-2">
                                                <p class="text-sm font-semibold text-ink">{{ $bucket->displayLabel() }}</p>
                                                @if ($bucket->timetable_block_label && ! $hideEnglishBlockChip)
                                                    <x-ui.badge tone="accent"><bdi dir="ltr">{{ $bucket->timetable_block_label }}</bdi></x-ui.badge>
                                                @endif
                                            </div>
                                            <p class="mt-1 text-xs font-medium text-primary-text">{{ $ruleText }}</p>
                                            <ul class="mt-2 flex flex-wrap gap-1.5">
                                                @foreach ($bSubjects as $mapping)
                                                    <li class="inline-flex items-center gap-1 rounded border border-border bg-surface-muted px-2 py-0.5 text-xs text-ink">
                                                        <span>{{ $mapping->subject?->displayName() }}</span>
                                                        @if ($mapping->default_qualification && $mapping->default_qualification->value === 'as_only')
                                                            <x-ui.badge tone="warning">{{ $mapping->default_qualification->label() }}</x-ui.badge>
                                                        @endif
                                                    </li>
                                                @endforeach
                                            </ul>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </x-ui.card>
                @endforeach

                @can('update', $selectedGroup)
                    @if ($levels->isNotEmpty())
                        <x-ui.card>
                            <h3 class="mb-3 text-sm font-semibold text-ink">{{ __('academic::screens.groups.add_bucket_heading') }}</h3>
                            <form method="post" action="{{ route('app.academic.study_groups.buckets.store', $selectedGroup) }}" class="grid gap-3 md:grid-cols-3">
                                @csrf
                                <x-ui.field :label="__('academic::screens.levels.single')" for="bucket_level" :required="true">
                                    <select id="bucket_level" name="education_level_uuid" required class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                                        @foreach ($levels as $lvl)
                                            <option value="{{ $lvl->uuid }}">{{ $lvl->displayName() }}</option>
                                        @endforeach
                                    </select>
                                </x-ui.field>
                                <x-ui.field :label="__('academic::screens.groups.bucket_code')" for="bucket_code" :required="true">
                                    <x-ui.input id="bucket_code" name="bucket_code" required maxlength="40" dir="ltr" />
                                </x-ui.field>
                                <x-ui.field :label="__('academic::screens.groups.block_label')" for="timetable_block_label">
                                    <x-ui.input id="timetable_block_label" name="timetable_block_label" maxlength="20" dir="ltr" />
                                </x-ui.field>
                                <x-ui.field :label="__('academic::screens.common.name_en')" for="bucket_label" :required="true">
                                    <x-ui.input id="bucket_label" name="label" required maxlength="100" />
                                </x-ui.field>
                                <x-ui.field :label="__('academic::screens.common.name_ur')" for="bucket_label_ur">
                                    <x-ui.input id="bucket_label_ur" name="label_ur" maxlength="100" dir="rtl" />
                                </x-ui.field>
                                <div class="grid grid-cols-2 gap-2">
                                    <x-ui.field :label="__('academic::screens.groups.min_choices')" for="min_choices" :required="true">
                                        <x-ui.input id="min_choices" name="min_choices" type="number" min="0" max="20" value="1" required />
                                    </x-ui.field>
                                    <x-ui.field :label="__('academic::screens.groups.max_choices')" for="max_choices" :required="true">
                                        <x-ui.input id="max_choices" name="max_choices" type="number" min="0" max="20" value="1" required />
                                    </x-ui.field>
                                </div>
                                <div class="md:col-span-3">
                                    <x-ui.button type="submit" variant="secondary" icon="plus">
                                        {{ __('academic::screens.groups.save_bucket_action') }}
                                    </x-ui.button>
                                </div>
                            </form>
                        </x-ui.card>
                    @endif
                @endcan
            @endif
        </div>
    </div>
@endcomponent
