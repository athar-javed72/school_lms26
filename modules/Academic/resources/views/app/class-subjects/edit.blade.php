@component('layouts.app', ['title' => __('academic::screens.class_subjects.title')])
    @if ($session)
        <x-slot:banner>
            <x-academic.session-banner :session="$session" :force="true" />
        </x-slot:banner>
    @endif

    <x-ui.page-header
        :title="__('academic::screens.class_subjects.title')"
        :subtitle="$academicClass->displayName().($session ? ' · '.$session->name : '')"
    >
        <x-slot:actions>
            <x-ui.button :href="route('app.academic.classes.show', ['academicClass' => $academicClass, 'tab' => 'subjects'])" variant="secondary">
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

    @if ($classSubjects->isEmpty())
        <x-ui.empty-state :title="__('academic::screens.class_subjects.empty_title')" :body="__('academic::screens.class_subjects.empty_body')" class="mb-6" />
    @else
        <div class="mb-6 space-y-3">
            @foreach ($classSubjects as $cs)
                @php
                    $compStr = collect($cs->components)->map(static fn (array $c): string => ($c['code'] ?? '').':'.($c['max'] ?? ''))->implode(',');
                    $subj = $cs->subject;
                @endphp
                @if ($subj)
                    <x-ui.card>
                        <form method="post" action="{{ route('app.academic.class_subjects.update', ['academicClass' => $academicClass, 'subject' => $subj]) }}" class="grid gap-3 md:grid-cols-6 md:items-end">
                            @csrf
                            @method('PUT')
                            <div class="md:col-span-1">
                                <p class="text-sm font-semibold text-ink">{{ $subj->displayName() }}</p>
                                <p class="text-xs text-ink-subtle"><bdi dir="ltr">{{ $subj->code }}</bdi></p>
                            </div>
                            <x-ui.field :label="__('academic::screens.class_subjects.requirement')" :for="'cs_req_'.$subj->uuid">
                                <select id="cs_req_{{ $subj->uuid }}" name="requirement" @disabled(! $canEdit) class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-2 py-1.5 text-sm text-ink">
                                    @foreach ($requirements as $req)
                                        <option value="{{ $req->value }}" @selected($cs->requirement === $req)>{{ $req->label() }}</option>
                                    @endforeach
                                </select>
                            </x-ui.field>
                            <x-ui.field :label="__('academic::screens.class_subjects.periods_per_week')" :for="'cs_per_'.$subj->uuid">
                                <x-ui.input :id="'cs_per_'.$subj->uuid" name="periods_per_week" type="number" min="1" max="60" :value="$cs->periods_per_week" :disabled="! $canEdit" />
                            </x-ui.field>
                            <x-ui.field :label="__('academic::screens.subjects.components')" :for="'cs_cmp_'.$subj->uuid">
                                <x-ui.input :id="'cs_cmp_'.$subj->uuid" name="components_input" :value="$compStr" dir="ltr" :disabled="! $canEdit" />
                            </x-ui.field>
                            <x-ui.field :label="__('academic::screens.class_subjects.bucket')" :for="'cs_bkt_'.$subj->uuid">
                                <select id="cs_bkt_{{ $subj->uuid }}" name="elective_bucket" @disabled(! $canEdit) class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-2 py-1.5 text-sm text-ink">
                                    <option value="">{{ __('academic::screens.common.none') }}</option>
                                    @foreach ($buckets as $bucket)
                                        <option value="{{ $bucket->bucket_code }}" @selected($cs->elective_bucket === $bucket->bucket_code)>
                                            {{ $bucket->displayLabel() }}
                                        </option>
                                    @endforeach
                                </select>
                            </x-ui.field>
                            <div class="flex flex-wrap items-center justify-end gap-2">
                                @if ($canEdit)
                                    <x-ui.button type="submit" variant="secondary" size="sm">{{ __('academic::screens.common.save_changes') }}</x-ui.button>
                                @endif
                            </div>
                        </form>
                        @can('delete', [\Modules\Academic\Models\ClassSubject::class, $academicClass])
                            @if ($canEdit)
                                <form method="post" action="{{ route('app.academic.class_subjects.destroy', ['academicClass' => $academicClass, 'subject' => $subj]) }}" class="mt-2 flex justify-end">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.button type="submit" variant="ghost" size="sm">{{ __('academic::screens.common.remove') }}</x-ui.button>
                                </form>
                            @endif
                        @endcan
                    </x-ui.card>
                @endif
            @endforeach
        </div>
    @endif

    @can('create', [\Modules\Academic\Models\ClassSubject::class, $academicClass])
        @if ($canCreate && $availableSubjects->isNotEmpty())
            <x-ui.card class="max-w-3xl">
                <h2 class="mb-4 text-base font-semibold text-ink">{{ __('academic::screens.class_subjects.add_heading') }}</h2>
                <form method="post" action="{{ route('app.academic.class_subjects.store', $academicClass) }}" class="grid gap-4 md:grid-cols-2">
                    @csrf
                    <x-ui.field :label="__('academic::screens.subjects.title')" for="add_cs_subject" :required="true">
                        <select id="add_cs_subject" name="subject_uuid" required class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                            @foreach ($availableSubjects as $sub)
                                <option value="{{ $sub->uuid }}">{{ $sub->displayName() }} ({{ $sub->code }})</option>
                            @endforeach
                        </select>
                    </x-ui.field>
                    <x-ui.field :label="__('academic::screens.class_subjects.requirement')" for="add_cs_req" :required="true">
                        <select id="add_cs_req" name="requirement" required class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                            @foreach ($requirements as $req)
                                <option value="{{ $req->value }}">{{ $req->label() }}</option>
                            @endforeach
                        </select>
                    </x-ui.field>
                    <x-ui.field :label="__('academic::screens.class_subjects.periods_per_week')" for="add_cs_periods" :required="true">
                        <x-ui.input id="add_cs_periods" name="periods_per_week" type="number" min="1" max="60" value="5" required />
                    </x-ui.field>
                    <x-ui.field :label="__('academic::screens.subjects.components_input')" for="add_cs_comp">
                        <x-ui.input id="add_cs_comp" name="components_input" dir="ltr" />
                    </x-ui.field>
                    <x-ui.field :label="__('academic::screens.class_subjects.bucket')" for="add_cs_bucket">
                        <select id="add_cs_bucket" name="elective_bucket" class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                            <option value="">{{ __('academic::screens.common.none') }}</option>
                            @foreach ($buckets as $bucket)
                                <option value="{{ $bucket->bucket_code }}">{{ $bucket->displayLabel() }}</option>
                            @endforeach
                        </select>
                    </x-ui.field>
                    <x-ui.field :label="__('academic::screens.class_subjects.qualification')" for="add_cs_qual">
                        <select id="add_cs_qual" name="qualification" class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                            <option value="">{{ __('academic::screens.common.none') }}</option>
                            @foreach ($qualifications as $qual)
                                <option value="{{ $qual->value }}">{{ $qual->label() }}</option>
                            @endforeach
                        </select>
                    </x-ui.field>
                    <div class="md:col-span-2 flex justify-end">
                        <x-ui.button type="submit" variant="primary" icon="plus">{{ __('academic::screens.class_subjects.add_action') }}</x-ui.button>
                    </div>
                </form>
            </x-ui.card>
        @endif
    @endcan
@endcomponent
