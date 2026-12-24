@component('layouts.app', ['title' => __('import_export::screens.map.title')])
    @php
        $steps = [
            __('import_export::screens.steps.type'),
            __('import_export::screens.steps.upload'),
            __('import_export::screens.steps.map'),
            __('import_export::screens.steps.validate'),
            __('import_export::screens.steps.import'),
        ];
    @endphp

    <x-ui.page-header :title="__('import_export::screens.map.title').' — '.__($definition->labelKey())" />
    <x-ui.stepper :steps="$steps" :current="3" />

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-surface p-4">
        <div class="space-y-1">
            <p class="text-sm font-medium text-ink">
                <bdi dir="ltr">{{ $job->storedFile?->original_name ?? '—' }}</bdi>
                <span class="mx-1 text-ink-muted">—</span>
                @number($job->total_rows)
                <span class="text-ink-muted">{{ __('import_export::screens.history.columns.rows') }}</span>
            </p>
            <p class="text-xs text-ink-muted">
                {{ __('import_export::screens.map.scan_status') }}:
                <x-ui.badge tone="info">{{ $job->storedFile?->scan_status->label() ?? '—' }}</x-ui.badge>
            </p>
        </div>

        @if ($savedMappings->isNotEmpty())
            <form method="get" action="{{ route('app.import_export.import_jobs.map', $job) }}" class="flex flex-wrap items-end gap-2">
                <x-ui.field :label="__('import_export::screens.map.saved_mapping')" for="saved_mapping_select">
                    <select id="saved_mapping_select" name="mapping" class="min-h-11 rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                        <option value="">{{ __('import_export::screens.map.saved_mapping_none') }}</option>
                        @foreach ($savedMappings as $saved)
                            <option value="{{ $saved->uuid }}" @selected($selectedMapping?->id === $saved->id)>
                                {{ $saved->name }}
                            </option>
                        @endforeach
                    </select>
                </x-ui.field>
                <x-ui.button type="submit" variant="secondary">{{ __('import_export::screens.map.apply_mapping') }}</x-ui.button>
            </form>
        @endif
    </div>

    <form
        method="post"
        action="{{ route('app.import_export.import_jobs.validate', $job) }}"
        x-data="importExportMapper"
        data-required="{{ json_encode($requiredKeys, JSON_UNESCAPED_UNICODE) }}"
        data-mapped-label="{{ __('import_export::screens.map.mapped') }}"
        data-ignored-label="{{ __('import_export::screens.map.ignored') }}"
        class="space-y-5"
    >
        @csrf
        @if ($selectedMapping)
            <input type="hidden" name="import_mapping_uuid" value="{{ $selectedMapping->uuid }}">
        @endif

        <x-ui.table :caption="__('import_export::screens.map.title')">
            <x-slot:head>
                <tr>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('import_export::screens.map.your_column') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('import_export::screens.map.sample') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('import_export::screens.map.maps_to') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('import_export::screens.map.status') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($headers as $index => $header)
                @php
                    $selectId = "map_col_{$index}";
                    $currentTarget = $mapping[$header] ?? '';
                @endphp
                <tr>
                    <td class="font-medium text-ink">
                        <label for="{{ $selectId }}">{{ $header }}</label>
                    </td>
                    <td class="max-w-[200px] truncate text-ink-muted">{{ ($sampleByHeader[$header] ?? '') !== '' ? $sampleByHeader[$header] : '—' }}</td>
                    <td>
                        <select
                            id="{{ $selectId }}"
                            name="mapping[{{ $header }}]"
                            data-map-select="{{ $header }}"
                            x-on:change="onChange"
                            class="min-h-11 w-full max-w-xs rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink"
                        >
                            <option value="">{{ __('import_export::screens.map.ignore') }}</option>
                            @foreach ($definition->columns() as $col)
                                <option value="{{ $col->key }}" @selected($currentTarget === $col->key)>
                                    {{ $col->label() }}@if ($col->required) ({{ __('ui.required') }})@endif
                                </option>
                            @endforeach
                        </select>
                    </td>
                    <td data-header-key="{{ $header }}">
                        <span x-show="isMapped" x-cloak class="inline-flex items-center gap-1 text-xs font-medium text-success-text">
                            <x-ui.icon name="check-circle" size="size-4" />
                            <span>{{ __('import_export::screens.map.mapped') }}</span>
                        </span>
                        <span x-show="isIgnored" x-cloak class="inline-flex items-center gap-1 text-xs text-ink-muted">
                            <x-ui.icon name="minus" size="size-4" />
                            <span>{{ __('import_export::screens.map.ignored') }}</span>
                        </span>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>

        <div x-show="hasMissing" x-cloak>
            <x-ui.alert tone="warning">
                {{ __('import_export::screens.map.required_missing') }}:
                <span class="font-semibold" x-text="missingText"></span>
            </x-ui.alert>
        </div>

        <div class="grid gap-4 rounded-lg border border-border bg-surface p-4 sm:grid-cols-3">
            <x-ui.field :label="__('import_export::screens.map.date_format')" for="date_format">
                <select id="date_format" name="date_format" class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                    @foreach ($dateFormats as $fmt)
                        <option value="{{ $fmt }}" @selected($selectedDateFormat === $fmt)>{{ $fmt }}</option>
                    @endforeach
                </select>
            </x-ui.field>

            @if ($definition->supportsUpdateMode())
                <x-ui.field :label="__('import_export::screens.map.duplicate_policy')" for="duplicate_mode">
                    <select id="duplicate_mode" name="duplicate_mode" class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                        <option value="skip">{{ __('import_export::screens.map.duplicate_skip') }}</option>
                        <option value="update">{{ __('import_export::screens.map.duplicate_update') }}</option>
                    </select>
                </x-ui.field>
            @else
                <input type="hidden" name="duplicate_mode" value="skip">
            @endif

            <x-ui.field :label="__('import_export::screens.map.save_mapping_name')" for="save_mapping_name" :error="$errors->first('save_mapping_name')">
                <x-ui.input
                    id="save_mapping_name"
                    name="save_mapping_name"
                    :placeholder="__('import_export::screens.map.save_mapping_placeholder')"
                />
            </x-ui.field>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-3">
            <x-ui.button :href="route('app.import_export.import_jobs.create', ['type' => $job->import_type])" variant="secondary">
                {{ __('import_export::screens.map.back') }}
            </x-ui.button>
            <x-ui.button type="submit" variant="primary" icon="list-checks">
                {{ __('import_export::screens.map.validate_button', ['count' => $job->total_rows]) }}
            </x-ui.button>
        </div>
    </form>
@endcomponent
