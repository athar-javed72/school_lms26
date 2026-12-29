@component('layouts.app', ['title' => __('academic::screens.wizard.title')])
    <x-ui.page-header
        :title="__('academic::screens.wizard.title')"
        :subtitle="__('academic::screens.wizard.subtitle')"
    >
        <x-slot:actions>
            <x-ui.button :href="route('app.academic.sessions.index', $selectedInstitution ? ['institution' => $selectedInstitution->uuid] : [])" variant="secondary">
                {{ __('ui.go_back') }}
            </x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.stepper
        :steps="[
            __('academic::screens.wizard.stepper.sessions'),
            __('academic::screens.wizard.stepper.branches_and_steps'),
            __('academic::screens.wizard.stepper.preview_and_run'),
        ]"
        :current="$step"
    />

    @if ($errors->any())
        <x-ui.alert tone="danger" class="mb-4">{{ $errors->first() }}</x-ui.alert>
    @endif

    @if ($step === 1)
        <x-ui.card class="max-w-3xl">
            <div class="space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border pb-3">
                <h2 class="text-base font-semibold text-ink">{{ __('academic::screens.wizard.step1_heading') }}</h2>
                <a
                    href="{{ route('app.academic.sessions.create', $selectedInstitution ? ['institution' => $selectedInstitution->uuid] : []) }}"
                    class="text-sm font-medium text-primary-text underline-offset-2 hover:underline"
                >
                    {{ __('academic::screens.wizard.first_session_link') }}
                </a>
            </div>

            @if ($institutions->count() > 1)
                <form method="get" action="{{ route('app.academic.sessions.wizard') }}" class="flex flex-wrap items-end gap-3">
                    <x-ui.field :label="__('academic::screens.common.institution')" for="wiz_filter_inst">
                        <select id="wiz_filter_inst" name="institution" class="min-h-11 rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                            @foreach ($institutions as $inst)
                                <option value="{{ $inst->uuid }}" @selected($selectedInstitution?->uuid === $inst->uuid)>
                                    {{ app()->getLocale() === 'ur' && $inst->name_ur ? $inst->name_ur : $inst->name }}
                                </option>
                            @endforeach
                        </select>
                    </x-ui.field>
                    <x-ui.button type="submit" variant="secondary">{{ __('academic::screens.common.apply_filters') }}</x-ui.button>
                </form>
            @endif

            @if ($selectedInstitution && $sessions->isNotEmpty())
                <form method="post" action="{{ route('app.academic.sessions.wizard.step1') }}" class="space-y-5">
                    @csrf
                    <input type="hidden" name="institution_uuid" value="{{ $selectedInstitution->uuid }}">

                    <x-ui.field :label="__('academic::screens.wizard.source_session')" for="source_session_uuid" :required="true">
                        <select id="source_session_uuid" name="source_session_uuid" required class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                            @foreach ($sessions as $s)
                                <option value="{{ $s->uuid }}" @selected(old('source_session_uuid', $source?->uuid) === $s->uuid)>
                                    {{ $s->name }} — {{ $s->track->label() }} ({{ $s->status->label() }})
                                </option>
                            @endforeach
                        </select>
                    </x-ui.field>

                    <fieldset class="space-y-3 rounded-lg border border-border bg-surface-muted p-4">
                        <legend class="px-1 text-sm font-semibold text-ink">{{ __('academic::screens.wizard.target_session') }}</legend>

                        @if ($planningSessions->isNotEmpty())
                            <label for="target_mode_existing" class="flex min-h-11 items-center gap-2 text-sm text-ink">
                                <input id="target_mode_existing" type="radio" name="target_mode" value="existing" @checked(old('target_mode', 'existing') === 'existing')>
                                <span>{{ __('academic::screens.wizard.use_existing_planning') }}</span>
                            </label>
                            <x-ui.field :label="__('academic::screens.wizard.existing_planning_session')" for="target_session_uuid">
                                <select id="target_session_uuid" name="target_session_uuid" class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                                    @foreach ($planningSessions as $ps)
                                        <option value="{{ $ps->uuid }}" @selected(old('target_session_uuid', $target?->uuid) === $ps->uuid)>
                                            {{ $ps->name }} — {{ $ps->track->label() }}
                                        </option>
                                    @endforeach
                                </select>
                            </x-ui.field>
                        @endif

                        <label for="target_mode_new" class="flex min-h-11 items-center gap-2 text-sm text-ink">
                            <input id="target_mode_new" type="radio" name="target_mode" value="new" @checked(old('target_mode', $planningSessions->isEmpty() ? 'new' : 'existing') === 'new')>
                            <span>{{ __('academic::screens.wizard.create_new_planning') }}</span>
                        </label>

                        <div class="grid gap-3 md:grid-cols-2">
                            <x-ui.field :label="__('academic::screens.common.track')" for="wiz_track">
                                <select id="wiz_track" name="track" class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                                    @foreach ($tracks as $track)
                                        <option value="{{ $track->value }}" @selected(old('track', $defaultTrack->value) === $track->value)>
                                            {{ $track->label() }}
                                        </option>
                                    @endforeach
                                </select>
                            </x-ui.field>
                            <x-ui.field :label="__('academic::screens.sessions.name')" for="wiz_name">
                                <x-ui.input id="wiz_name" name="name" :value="old('name', $defaults['suggested_name'] ?? '')" dir="ltr" maxlength="30" />
                            </x-ui.field>
                            <x-ui.field :label="__('academic::screens.sessions.starts_on')" for="wiz_starts_on">
                                <x-ui.input id="wiz_starts_on" name="starts_on" type="date" :value="old('starts_on', isset($defaults) ? $defaults['starts_on']->toDateString() : '')" />
                            </x-ui.field>
                            <x-ui.field :label="__('academic::screens.sessions.ends_on')" for="wiz_ends_on">
                                <x-ui.input id="wiz_ends_on" name="ends_on" type="date" :value="old('ends_on', isset($defaults) ? $defaults['ends_on']->toDateString() : '')" />
                            </x-ui.field>
                            <x-ui.field :label="__('academic::screens.sessions.admission_opens_on')" for="wiz_adm_open">
                                <x-ui.input id="wiz_adm_open" name="admission_opens_on" type="date" :value="old('admission_opens_on', isset($defaults) ? $defaults['admission_opens_on']->toDateString() : '')" />
                            </x-ui.field>
                            <x-ui.field :label="__('academic::screens.sessions.admission_closes_on')" for="wiz_adm_close">
                                <x-ui.input id="wiz_adm_close" name="admission_closes_on" type="date" :value="old('admission_closes_on', isset($defaults) ? $defaults['admission_closes_on']->toDateString() : '')" />
                            </x-ui.field>
                            <x-ui.field :label="__('academic::screens.sessions.promotion_date')" for="wiz_promo">
                                <x-ui.input id="wiz_promo" name="promotion_date" type="date" :value="old('promotion_date', isset($defaults) ? $defaults['promotion_date']->toDateString() : '')" />
                            </x-ui.field>
                        </div>
                    </fieldset>

                    <div class="flex justify-end">
                        <x-ui.button type="submit" variant="primary">{{ __('academic::screens.wizard.next_step') }}</x-ui.button>
                    </div>
                </form>
            @else
                <x-ui.empty-state
                    :title="__('academic::screens.wizard.no_source_title')"
                    :body="__('academic::screens.wizard.no_source_body')"
                />
            @endif
            </div>
        </x-ui.card>
    @elseif ($step === 2 && $source && $target && $selectedInstitution)
        <x-ui.card class="max-w-3xl">
            <div class="space-y-5">
            <h2 class="text-base font-semibold text-ink">{{ __('academic::screens.wizard.step2_heading') }}</h2>
            <p class="text-sm text-ink-muted">
                {{ __('academic::screens.wizard.copying_summary', ['source' => $source->name, 'target' => $target->name]) }}
            </p>

            <form method="post" action="{{ route('app.academic.sessions.wizard.preview') }}" class="space-y-5">
                @csrf
                <input type="hidden" name="institution_uuid" value="{{ $selectedInstitution->uuid }}">
                <input type="hidden" name="source_session_uuid" value="{{ $source->uuid }}">
                <input type="hidden" name="target_session_uuid" value="{{ $target->uuid }}">

                <fieldset class="space-y-2 rounded-lg border border-border bg-surface-muted p-4">
                    <legend class="px-1 text-sm font-semibold text-ink">{{ __('academic::screens.wizard.branches_heading') }}</legend>
                    @forelse ($eligibleBranches as $branch)
                        <label for="wiz_branch_{{ $branch->uuid }}" class="flex min-h-11 items-center gap-2 text-sm text-ink">
                            <input
                                id="wiz_branch_{{ $branch->uuid }}"
                                type="checkbox"
                                name="branches[]"
                                value="{{ $branch->uuid }}"
                                @checked(in_array($branch->uuid, $selectedBranchUuids, true))
                            >
                            <span>{{ $branch->name }}</span>
                        </label>
                    @empty
                        <p class="text-sm text-ink-subtle">{{ __('academic::screens.wizard.no_eligible_branches') }}</p>
                    @endforelse
                </fieldset>

                <fieldset class="space-y-2 rounded-lg border border-border bg-surface-muted p-4">
                    <legend class="px-1 text-sm font-semibold text-ink">{{ __('academic::screens.wizard.copy_steps_heading') }}</legend>
                    @foreach ($registeredSteps as $copyStep)
                        <label for="wiz_step_{{ $copyStep->key() }}" class="flex min-h-11 items-start gap-2.5 text-sm text-ink">
                            @if ($copyStep->isRequired())
                                <input type="hidden" name="copy_steps[]" value="{{ $copyStep->key() }}">
                                <input id="wiz_step_{{ $copyStep->key() }}" type="checkbox" checked disabled class="mt-1">
                            @else
                                <input
                                    id="wiz_step_{{ $copyStep->key() }}"
                                    type="checkbox"
                                    name="copy_steps[]"
                                    value="{{ $copyStep->key() }}"
                                    @checked(in_array($copyStep->key(), $selectedStepKeys, true))
                                    class="mt-1"
                                >
                            @endif
                            <span>
                                <span class="block font-medium">{{ __($copyStep->labelKey()) }}</span>
                                <span class="block text-xs text-ink-muted">{{ __($copyStep->descriptionKey()) }}</span>
                            </span>
                        </label>
                    @endforeach
                </fieldset>

                <div class="flex flex-wrap items-center justify-between gap-2">
                    <x-ui.button :href="route('app.academic.sessions.wizard', ['step' => 1, 'institution' => $selectedInstitution->uuid, 'source' => $source->uuid, 'target' => $target->uuid])" variant="secondary">
                        {{ __('academic::screens.wizard.previous_step') }}
                    </x-ui.button>
                    <x-ui.button type="submit" variant="primary" :disabled="$eligibleBranches->isEmpty()">
                        {{ __('academic::screens.wizard.preview_action') }}
                    </x-ui.button>
                </div>
            </form>
            </div>
        </x-ui.card>
    @elseif ($step === 3 && $source && $target && $preview !== null)
        <div class="space-y-5">
            <x-ui.card>
                <div class="space-y-4">
                <h2 class="text-base font-semibold text-ink">{{ __('academic::screens.wizard.step3_heading') }}</h2>
                <p class="text-sm text-ink-muted">
                    {{ __('academic::screens.wizard.copying_summary', ['source' => $source->name, 'target' => $target->name]) }}
                </p>

                <x-ui.table :caption="__('academic::screens.wizard.preview_table_caption')">
                    <x-slot:head>
                        <tr>
                            <th scope="col" class="px-4 py-3 text-start">{{ __('academic::screens.common.branch') }}</th>
                            <th scope="col" class="px-4 py-3 text-end">{{ __('academic::screens.wizard.classes_to_create') }}</th>
                            <th scope="col" class="px-4 py-3 text-end">{{ __('academic::screens.wizard.sections_to_create') }}</th>
                            <th scope="col" class="px-4 py-3 text-end">{{ __('academic::screens.wizard.subjects_to_create') }}</th>
                            <th scope="col" class="px-4 py-3 text-end">{{ __('academic::screens.wizard.classes_skipped') }}</th>
                            <th scope="col" class="px-4 py-3 text-end">{{ __('academic::screens.wizard.classes_refused') }}</th>
                        </tr>
                    </x-slot:head>
                    @foreach ($preview['branches'] as $branchPreview)
                        <tr>
                            <td class="px-4 py-3 font-medium text-ink">{{ $branchPreview->branchName }}</td>
                            <td class="px-4 py-3 text-end"><bdi dir="ltr">{{ $branchPreview->classesToCreate }}</bdi></td>
                            <td class="px-4 py-3 text-end"><bdi dir="ltr">{{ $branchPreview->sectionsToCreate }}</bdi></td>
                            <td class="px-4 py-3 text-end"><bdi dir="ltr">{{ $branchPreview->subjectsToCreate }}</bdi></td>
                            <td class="px-4 py-3 text-end"><bdi dir="ltr">{{ $branchPreview->classesSkipped }}</bdi></td>
                            <td class="px-4 py-3 text-end"><bdi dir="ltr">{{ count($branchPreview->refused) }}</bdi></td>
                        </tr>
                    @endforeach
                </x-ui.table>

                @foreach ($preview['branches'] as $branchPreview)
                    @if ($branchPreview->refused !== [])
                        <x-ui.alert tone="danger">
                            <p class="font-semibold">{{ __('academic::screens.wizard.refused_heading', ['branch' => $branchPreview->branchName]) }}</p>
                            <ul class="mt-1 list-disc ps-5 text-sm">
                                @foreach ($branchPreview->refused as $ref)
                                    <li>{{ $ref['name'] }}: {{ $ref['reason'] }}</li>
                                @endforeach
                            </ul>
                        </x-ui.alert>
                    @endif
                    @if ($branchPreview->warnings !== [])
                        <x-ui.alert tone="warning">
                            <p class="font-semibold">{{ __('academic::screens.wizard.warnings_heading', ['branch' => $branchPreview->branchName]) }}</p>
                            <ul class="mt-1 list-disc ps-5 text-sm">
                                @foreach ($branchPreview->warnings as $warn)
                                    <li>{{ $warn }}</li>
                                @endforeach
                            </ul>
                        </x-ui.alert>
                    @endif
                @endforeach
                </div>
            </x-ui.card>

            <x-ui.card class="max-w-3xl">
                <div class="space-y-4">
                <form method="post" action="{{ route('app.academic.sessions.wizard.run') }}" class="space-y-4">
                    @csrf
                    <input type="hidden" name="source_session_uuid" value="{{ $source->uuid }}">
                    <input type="hidden" name="target_session_uuid" value="{{ $target->uuid }}">
                    @foreach ($selectedBranchUuids as $bUuid)
                        <input type="hidden" name="branches[]" value="{{ $bUuid }}">
                    @endforeach
                    @foreach ($selectedStepKeys as $sKey)
                        <input type="hidden" name="copy_steps[]" value="{{ $sKey }}">
                    @endforeach

                    <p class="text-sm text-ink">
                        {{ __('academic::screens.wizard.run_confirm_summary', [
                            'classes' => $preview['totals']['classes_to_create'],
                            'sections' => $preview['totals']['sections_to_create'],
                            'subjects' => $preview['totals']['subjects_to_create'],
                            'skipped' => $preview['totals']['classes_skipped'],
                        ]) }}
                    </p>

                    <x-ui.field :label="__('ui.typed_confirmation_label', ['value' => $target->name])" for="wizard_confirm_name" :required="true">
                        <x-ui.input id="wizard_confirm_name" name="confirm_name" autocomplete="off" dir="ltr" required />
                    </x-ui.field>

                    <x-ui.field :label="__('ui.reason')" for="wizard_reason" :required="true">
                        <x-ui.input id="wizard_reason" name="reason" minlength="10" maxlength="500" :value="old('reason')" required />
                    </x-ui.field>

                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <x-ui.button :href="route('app.academic.sessions.wizard', ['step' => 2, 'institution' => $selectedInstitution?->uuid, 'source' => $source->uuid, 'target' => $target->uuid, 'branches' => $selectedBranchUuids, 'copy_steps' => $selectedStepKeys])" variant="secondary">
                            {{ __('academic::screens.wizard.previous_step') }}
                        </x-ui.button>
                        <x-ui.button type="submit" variant="primary" icon="check">
                            {{ __('academic::screens.wizard.run_action') }}
                        </x-ui.button>
                    </div>
                </form>
                </div>
            </x-ui.card>
        </div>
    @endif
@endcomponent
