@component('layouts.app', ['title' => __('import_export::screens.preview.title')])
    @php
        $steps = [
            __('import_export::screens.steps.type'),
            __('import_export::screens.steps.upload'),
            __('import_export::screens.steps.map'),
            __('import_export::screens.steps.validate'),
            __('import_export::screens.steps.import'),
        ];
        $isValidating = $job->status === \Modules\ImportExport\Enums\ImportJobStatus::Validating;
        $canCommit = $job->status === \Modules\ImportExport\Enums\ImportJobStatus::Validated && $job->valid_rows > 0;
    @endphp

    <x-ui.page-header :title="__('import_export::screens.preview.title').' — '.__($definition->labelKey())">
        <x-slot:actions>
            <x-ui.button :href="route('app.import_export.import_jobs.map', $job)" variant="secondary">
                {{ __('import_export::screens.preview.back_to_map') }}
            </x-ui.button>
            @if ($job->errorFile)
                <x-ui.button :href="route('app.import_export.import_jobs.error_file', $job)" variant="secondary" icon="download">
                    {{ __('import_export::screens.preview.download_errors') }}
                </x-ui.button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.stepper :steps="$steps" :current="4" />

    @if ($isValidating)
        <x-ui.alert tone="info" class="mb-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <span>{{ __('import_export::screens.preview.validating_banner') }}</span>
                <x-ui.button :href="route('app.import_export.import_jobs.preview', $job)" size="sm" variant="secondary">
                    {{ __('import_export::screens.preview.refresh') }}
                </x-ui.button>
            </div>
        </x-ui.alert>
    @endif

    <div class="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <x-ui.card>
            <p class="text-xs font-medium text-ink-muted">{{ __('import_export::screens.preview.valid_count') }}</p>
            <p class="mt-1 text-2xl font-semibold text-success-text">@number($job->valid_rows)</p>
        </x-ui.card>
        <x-ui.card>
            <p class="text-xs font-medium text-ink-muted">{{ __('import_export::screens.preview.warning_count') }}</p>
            <p class="mt-1 text-2xl font-semibold text-warning-text">@number($job->warning_rows)</p>
        </x-ui.card>
        <x-ui.card>
            <p class="text-xs font-medium text-ink-muted">{{ __('import_export::screens.preview.error_count') }}</p>
            <p class="mt-1 text-2xl font-semibold text-danger-text">@number($job->error_rows)</p>
        </x-ui.card>
        <x-ui.card>
            <p class="text-xs font-medium text-ink-muted">{{ __('import_export::screens.preview.duplicate_count') }}</p>
            <p class="mt-1 text-2xl font-semibold text-info-text">@number($duplicateRows->count())</p>
        </x-ui.card>
    </div>

    <p class="mb-4 text-xs text-ink-muted">
        {{ __('import_export::screens.preview.showing_first', ['limit' => $previewLimit]) }}
    </p>

    <div class="space-y-6">
        @foreach ([
            ['title' => __('import_export::screens.preview.tab_errors'), 'items' => $errorRows],
            ['title' => __('import_export::screens.preview.tab_duplicates'), 'items' => $duplicateRows],
            ['title' => __('import_export::screens.preview.tab_warnings'), 'items' => $warningRows],
            ['title' => __('import_export::screens.preview.tab_valid'), 'items' => $validRows],
        ] as $section)
            <section class="space-y-2">
                <h2 class="text-base font-semibold text-ink">{{ $section['title'] }}</h2>
                @if ($section['items']->isEmpty())
                    <p class="rounded-md border border-border bg-surface px-4 py-3 text-sm text-ink-muted">
                        {{ __('import_export::screens.preview.empty_category') }}
                    </p>
                @else
                    <x-ui.table :caption="$section['title']">
                        <x-slot:head>
                            <tr>
                                <th scope="col" class="px-4 py-2 text-start">{{ __('import_export::screens.preview.row_number') }}</th>
                                <th scope="col" class="px-4 py-2 text-start">{{ __('import_export::screens.preview.data') }}</th>
                                <th scope="col" class="px-4 py-2 text-start">{{ __('import_export::screens.preview.reasons') }}</th>
                            </tr>
                        </x-slot:head>
                        @foreach ($section['items'] as $row)
                            @php
                                $rowData = $row->data['mapped'] ?? $row->data;
                                $displayData = is_array($row->data['display'] ?? null) ? $row->data['display'] : [];
                                $summaryParts = [];
                                if (is_array($rowData)) {
                                    foreach ($rowData as $k => $v) {
                                        if ($v !== null && $v !== '') {
                                            $colLabel = $columnLabels[$k] ?? $k;
                                            $displayVal = $displayData[$k] ?? $v;
                                            $summaryParts[] = "{$colLabel}: {$displayVal}";
                                        }
                                    }
                                }
                                $errs = $row->messages['errors'] ?? [];
                                $warns = $row->messages['warnings'] ?? [];
                                $msgLines = [];
                                foreach ($errs as $m) {
                                    $msgLines[] = is_array($m) ? (string) ($m['message'] ?? '') : (string) $m;
                                }
                                foreach ($warns as $m) {
                                    $msgLines[] = is_array($m) ? (string) ($m['message'] ?? '') : (string) $m;
                                }
                            @endphp
                            <tr>
                                <td>@number($row->row_number)</td>
                                <td class="max-w-md truncate text-xs text-ink-muted">{{ implode(' · ', $summaryParts) }}</td>
                                <td class="text-xs text-ink">{{ $msgLines !== [] ? implode(' | ', $msgLines) : '—' }}</td>
                            </tr>
                        @endforeach
                    </x-ui.table>
                @endif
            </section>
        @endforeach
    </div>

    <div class="mt-6 flex flex-wrap items-center justify-between gap-4 rounded-lg border border-border bg-surface p-4">
        <p class="text-sm text-ink-muted">{{ __('import_export::screens.preview.commit_help') }}</p>
        <form method="post" action="{{ route('app.import_export.import_jobs.commit', $job) }}">
            @csrf
            <x-ui.button
                type="submit"
                variant="primary"
                icon="check-circle"
                :disabled="! $canCommit"
                :reason="! $canCommit ? __('import_export::screens.preview.commit_disabled_reason') : null"
            >
                {{ __('import_export::screens.preview.commit_button', ['count' => $job->valid_rows]) }}
            </x-ui.button>
        </form>
    </div>
@endcomponent
