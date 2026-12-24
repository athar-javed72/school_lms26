@component('layouts.app', ['title' => __('import_export::screens.create.title')])
    @php
        $steps = [
            __('import_export::screens.steps.type'),
            __('import_export::screens.steps.upload'),
            __('import_export::screens.steps.map'),
            __('import_export::screens.steps.validate'),
            __('import_export::screens.steps.import'),
        ];
        $maxMb = (int) max(1, round($maxBytes / (1024 * 1024)));
    @endphp

    <x-ui.page-header :title="__('import_export::screens.create.title')" />
    <x-ui.stepper :steps="$steps" :current="2" />

    @if ($allowedTypes === [])
        <x-ui.empty-state :title="__('import_export::screens.create.no_types')" />
    @else
        <div class="grid gap-6 lg:grid-cols-3">
            <x-ui.card class="lg:col-span-2">
                <form method="post" action="{{ route('app.import_export.import_jobs.store') }}" enctype="multipart/form-data" class="space-y-5">
                    @csrf

                    <x-ui.field :label="__('import_export::screens.create.type_label')" for="import_type" :error="$errors->first('import_type')">
                        <select id="import_type" name="import_type" required class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                            @foreach ($allowedTypes as $def)
                                <option value="{{ $def->key() }}" @selected($activeDefinition?->key() === $def->key())>
                                    {{ __($def->labelKey()) }}
                                </option>
                            @endforeach
                        </select>
                    </x-ui.field>

                    <x-ui.field
                        :label="__('import_export::screens.create.file_label')"
                        for="import_file"
                        :help="__('import_export::screens.create.file_help', ['mb' => $maxMb])"
                        :error="$errors->first('file')"
                    >
                        <input
                            id="import_file"
                            name="file"
                            type="file"
                            accept=".xlsx,.csv"
                            required
                            class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink"
                        >
                    </x-ui.field>

                    <x-ui.alert tone="info">
                        {{ __('import_export::screens.create.virus_scan_note') }}
                    </x-ui.alert>

                    <div class="flex flex-wrap items-center gap-3">
                        <x-ui.button type="submit" variant="primary" icon="upload">
                            {{ __('import_export::screens.create.upload_submit') }}
                        </x-ui.button>
                        <x-ui.button :href="route('app.import_export.import_jobs.index')" variant="ghost">
                            {{ __('ui.cancel') }}
                        </x-ui.button>
                    </div>
                </form>
            </x-ui.card>

            @if ($activeDefinition !== null)
                <x-ui.card>
                    <h2 class="text-base font-semibold text-ink">{{ __($activeDefinition->labelKey()) }}</h2>
                    @if ($activeDefinition->descriptionKey())
                        <p class="mt-2 text-sm text-ink-muted">{{ __($activeDefinition->descriptionKey()) }}</p>
                    @endif
                    <p class="mt-3 text-xs text-ink-muted">{{ __('import_export::screens.create.template_help') }}</p>
                    <div class="mt-4 flex flex-col gap-2">
                        <x-ui.button
                            :href="route('app.import_export.templates.download', ['type' => $activeDefinition->key(), 'locale' => 'en'])"
                            variant="secondary"
                            icon="download"
                        >
                            {{ __('import_export::screens.create.download_template_en') }}
                        </x-ui.button>
                        <x-ui.button
                            :href="route('app.import_export.templates.download', ['type' => $activeDefinition->key(), 'locale' => 'ur'])"
                            variant="secondary"
                            icon="download"
                        >
                            {{ __('import_export::screens.create.download_template_ur') }}
                        </x-ui.button>
                    </div>
                </x-ui.card>
            @endif
        </div>
    @endif
@endcomponent
