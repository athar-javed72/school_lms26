@component('layouts.app', ['title' => __('academic::screens.onboarding.title')])
    <x-ui.page-header
        :title="__('academic::screens.onboarding.title')"
        :subtitle="__('academic::screens.onboarding.subtitle')"
    >
        <x-slot:actions>
            <x-ui.button :href="route('app.organization.onboarding.show')" variant="secondary">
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

    <div class="mb-4 flex items-center gap-2">
        <span class="text-sm font-medium text-ink-muted">{{ __('academic::screens.common.status') }}:</span>
        <x-ui.status-pill :status="$isComplete ? 'completed' : 'pending'" />
    </div>

    <form method="post" action="{{ route('app.academic.onboarding.store') }}" class="max-w-4xl space-y-6">
        @csrf

        @foreach ($institutionData as $item)
            @php
                $inst = $item['institution'];
                $existingSession = $item['session'];
                $dates = $item['defaults'];
            @endphp
            <x-ui.card>
                <div class="space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border pb-3">
                    <h2 class="text-base font-semibold text-ink">
                        {{ app()->getLocale() === 'ur' && $inst->name_ur ? $inst->name_ur : $inst->name }}
                    </h2>
                    <x-ui.badge tone="info">{{ $inst->curriculum->label() }}</x-ui.badge>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <x-ui.field :label="__('academic::screens.onboarding.curriculum')" :for="'onb_curr_'.$inst->uuid">
                        <select
                            id="onb_curr_{{ $inst->uuid }}"
                            name="institutions[{{ $inst->uuid }}][curriculum]"
                            @disabled($item['has_levels'])
                            class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink disabled:bg-surface-muted"
                        >
                            @foreach ($curriculums as $curr)
                                <option value="{{ $curr->value }}" @selected($inst->curriculum === $curr)>
                                    {{ $curr->label() }}
                                </option>
                            @endforeach
                        </select>
                        @if ($item['has_levels'])
                            <input type="hidden" name="institutions[{{ $inst->uuid }}][curriculum]" value="{{ $inst->curriculum->value }}">
                            <p class="mt-1 text-xs text-ink-subtle">{{ __('academic::screens.onboarding.curriculum_locked') }}</p>
                        @endif
                    </x-ui.field>

                    <div class="flex items-start md:pt-7">
                        <label for="onb_tpl_{{ $inst->uuid }}" class="flex min-h-11 items-center gap-2 text-sm text-ink">
                            <input type="hidden" name="institutions[{{ $inst->uuid }}][apply_template]" value="0">
                            <input
                                id="onb_tpl_{{ $inst->uuid }}"
                                type="checkbox"
                                name="institutions[{{ $inst->uuid }}][apply_template]"
                                value="1"
                                @checked(! $item['has_levels'])
                            >
                            <span>{{ __('academic::screens.onboarding.apply_template') }}</span>
                        </label>
                    </div>
                </div>

                @if ($existingSession)
                    <p class="text-sm text-ink-muted">
                        {{ __('academic::screens.onboarding.session_exists', ['name' => $existingSession->name, 'status' => $existingSession->status->label()]) }}
                    </p>
                @else
                    <div class="grid gap-4 md:grid-cols-3">
                        <x-ui.field :label="__('academic::screens.sessions.name')" :for="'onb_sess_'.$inst->uuid">
                            <x-ui.input id="onb_sess_{{ $inst->uuid }}" name="institutions[{{ $inst->uuid }}][session_name]" :value="$dates['suggested_name']" dir="ltr" maxlength="30" />
                        </x-ui.field>
                        <x-ui.field :label="__('academic::screens.sessions.starts_on')" :for="'onb_start_'.$inst->uuid">
                            <x-ui.input id="onb_start_{{ $inst->uuid }}" name="institutions[{{ $inst->uuid }}][starts_on]" type="date" :value="$dates['starts_on']->toDateString()" />
                        </x-ui.field>
                        <x-ui.field :label="__('academic::screens.sessions.ends_on')" :for="'onb_end_'.$inst->uuid">
                            <x-ui.input id="onb_end_{{ $inst->uuid }}" name="institutions[{{ $inst->uuid }}][ends_on]" type="date" :value="$dates['ends_on']->toDateString()" />
                        </x-ui.field>
                    </div>
                @endif
                </div>
            </x-ui.card>
        @endforeach

        @if ($isScenarioA)
            <x-ui.card>
                <div class="space-y-4">
                <h2 class="text-base font-semibold text-ink">{{ __('academic::screens.onboarding.scenario_a_heading') }}</h2>
                @if ($scenarioALevels === [])
                    <p class="text-sm text-ink-muted">{{ __('academic::screens.onboarding.apply_first_hint') }}</p>
                @else
                    <div class="grid gap-4 md:grid-cols-2">
                        <x-ui.field :label="__('academic::screens.onboarding.default_section_name')" for="onb_section_name" :required="true">
                            <x-ui.input id="onb_section_name" name="section_name" value="A" maxlength="30" dir="ltr" required />
                        </x-ui.field>
                        <x-ui.field :label="__('academic::screens.onboarding.default_section_capacity')" for="onb_section_capacity" :required="true">
                            <x-ui.input id="onb_section_capacity" name="section_capacity" type="number" min="1" max="65535" value="40" dir="ltr" required />
                        </x-ui.field>
                    </div>

                    <div class="space-y-3">
                        @foreach ($scenarioALevels as $entry)
                            @php
                                $lvl = $entry['level'];
                                $lvlGroups = $entry['groups'];
                                $autoTick = $entry['auto_tick'];
                            @endphp
                            <div class="rounded-md border border-border bg-surface-muted p-3">
                                <p class="mb-2 text-sm font-semibold text-ink">{{ $lvl->displayName() }}</p>
                                <div class="flex flex-wrap gap-x-5 gap-y-2">
                                    @foreach ($lvlGroups as $grp)
                                        @php $pairId = 'pair_'.$lvl->uuid.'_'.$grp->uuid; @endphp
                                        <label for="{{ $pairId }}" class="inline-flex min-h-11 items-center gap-2 text-sm text-ink">
                                            <input
                                                id="{{ $pairId }}"
                                                type="checkbox"
                                                name="class_pairs[]"
                                                value="{{ $lvl->uuid }}|{{ $grp->uuid }}"
                                                @checked($autoTick)
                                            >
                                            <span>{{ $grp->shortDisplayName() }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
                </div>
            </x-ui.card>
        @else
            <x-ui.alert tone="info">
                {{ __('academic::screens.onboarding.scenario_b_note') }}
                <a href="{{ route('app.academic.classes.index') }}" class="ms-2 font-semibold underline">
                    {{ __('academic::screens.classes.title') }}
                </a>
            </x-ui.alert>
        @endif

        <div class="flex justify-end">
            <x-ui.button type="submit" variant="primary" icon="check">
                {{ __('academic::screens.onboarding.save_action') }}
            </x-ui.button>
        </div>
    </form>
@endcomponent
