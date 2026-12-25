@component('layouts.app', ['title' => __('import_export::screens.show.title')])
    <x-ui.page-header :title="__('import_export::screens.show.title').' — '.__($definition->labelKey())">
        <x-slot:actions>
            <x-ui.button :href="route('app.import_export.import_jobs.index')" variant="secondary">
                {{ __('import_export::screens.show.back_to_history') }}
            </x-ui.button>
            @if ($job->bulkOperation && auth()->user()?->can('view', $job->bulkOperation))
                <x-ui.button :href="route('app.core.bulk_operations.show', $job->bulkOperation)" variant="secondary">
                    {{ __('import_export::screens.show.open_progress') }}
                </x-ui.button>
            @endif
            @if ($job->errorFile)
                <x-ui.button :href="route('app.import_export.import_jobs.error_file', $job)" variant="primary" icon="download">
                    {{ __('import_export::screens.show.download_errors') }}
                </x-ui.button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <div class="mb-6 flex flex-wrap gap-3">
        <x-ui.card class="min-w-fit flex-1">
            <p class="text-xs font-medium text-ink-muted">{{ __('import_export::screens.show.status') }}</p>
            <div class="mt-2"><x-ui.status-pill :status="$job->status" /></div>
        </x-ui.card>
        <x-ui.card class="min-w-28 flex-1">
            <p class="text-xs font-medium text-ink-muted">{{ __('import_export::screens.show.total_rows') }}</p>
            <p class="mt-1 text-xl font-semibold text-ink">@number($job->total_rows)</p>
        </x-ui.card>
        <x-ui.card class="min-w-28 flex-1">
            <p class="text-xs font-medium text-ink-muted">{{ __('import_export::screens.show.imported_rows') }}</p>
            <p class="mt-1 text-xl font-semibold text-success-text">@number($job->imported_rows)</p>
        </x-ui.card>
        <x-ui.card class="min-w-28 flex-1">
            <p class="text-xs font-medium text-ink-muted">{{ __('import_export::screens.show.warning_rows') }}</p>
            <p class="mt-1 text-xl font-semibold text-warning-text">@number($job->warning_rows)</p>
        </x-ui.card>
        <x-ui.card class="min-w-28 flex-1">
            <p class="text-xs font-medium text-ink-muted">{{ __('import_export::screens.show.error_rows') }}</p>
            <p class="mt-1 text-xl font-semibold text-danger-text">@number($job->error_rows)</p>
        </x-ui.card>
    </div>

    <x-ui.alert tone="info" class="mb-6">
        {{ __('import_export::screens.show.no_rollback_note') }}
        <span class="ms-2 text-xs text-ink-muted">
            ({{ __('import_export::screens.show.scan_status') }}: {{ $job->storedFile?->scan_status->label() ?? '—' }})
        </span>
    </x-ui.alert>

    <form method="get" class="mb-4 flex flex-wrap items-end gap-3">
        <x-ui.field :label="__('import_export::screens.show.filter_status')" for="row_status">
            <select id="row_status" name="status" class="min-h-11 rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                <option value="">{{ __('import_export::screens.show.all_statuses') }}</option>
                @foreach (\Modules\ImportExport\Enums\ImportJobRowStatus::cases() as $rowStatus)
                    <option value="{{ $rowStatus->value }}" @selected($statusFilter === $rowStatus->value)>
                        {{ $rowStatus->label() }}
                    </option>
                @endforeach
            </select>
        </x-ui.field>
        <x-ui.button type="submit" variant="secondary">{{ __('import_export::screens.show.filter') }}</x-ui.button>
    </form>

    @if ($rows->isEmpty())
        <x-ui.empty-state :title="__('import_export::screens.show.empty_rows')" />
    @else
        <x-ui.table :caption="__('import_export::screens.show.title')">
            <x-slot:head>
                <tr>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('import_export::screens.show.row_number') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('import_export::screens.show.status') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('import_export::screens.show.data') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('import_export::screens.show.messages') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('import_export::screens.show.record') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($rows as $row)
                @php
                    $mapped = $row->data['mapped'] ?? $row->data;
                    $displayData = is_array($row->data['display'] ?? null) ? $row->data['display'] : [];
                    $parts = [];
                    if (is_array($mapped)) {
                        foreach ($mapped as $k => $v) {
                            if ($v !== null && $v !== '') {
                                $colLabel = $columnLabels[$k] ?? $k;
                                $displayVal = $displayData[$k] ?? $v;
                                $parts[] = "{$colLabel}: {$displayVal}";
                            }
                        }
                    }
                    $messages = [];
                    foreach (($row->messages['errors'] ?? []) as $m) {
                        $messages[] = is_array($m) ? (string) ($m['message'] ?? '') : (string) $m;
                    }
                    foreach (($row->messages['warnings'] ?? []) as $m) {
                        $messages[] = is_array($m) ? (string) ($m['message'] ?? '') : (string) $m;
                    }
                @endphp
                <tr>
                    <td>@number($row->row_number)</td>
                    <td><x-ui.status-pill :status="$row->status" /></td>
                    <td class="max-w-md truncate text-xs text-ink-muted">{{ implode(' · ', $parts) }}</td>
                    <td class="text-xs text-ink">{{ $messages !== [] ? implode(' | ', $messages) : '—' }}</td>
                    <td class="text-xs text-ink-muted">
                        @if ($row->created_record_type)
                            @php
                                $recordTypeKey = "import_export::enums.record_type.{$row->created_record_type}";
                                $recordTypeLabel = __($recordTypeKey);
                            @endphp
                            {{ $recordTypeLabel !== $recordTypeKey ? $recordTypeLabel : ucfirst(str_replace('_', ' ', $row->created_record_type)) }}
                        @else
                            —
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <div class="mt-4">{{ $rows->links() }}</div>
    @endif
@endcomponent
