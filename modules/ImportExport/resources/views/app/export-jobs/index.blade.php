@component('layouts.app', ['title' => __('import_export::screens.exports.title')])
    <x-ui.page-header :title="__('import_export::screens.exports.title')" />

    <x-ui.alert tone="info" class="mb-6">
        {{ __('import_export::screens.exports.security_note') }}
    </x-ui.alert>

    @if ($exports->isEmpty())
        <x-ui.empty-state :title="__('import_export::screens.exports.empty')" />
    @else
        <x-ui.table :caption="__('import_export::screens.exports.title')">
            <x-slot:head>
                <tr>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('import_export::screens.exports.columns.type') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('import_export::screens.exports.columns.format') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('import_export::screens.exports.columns.status') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('import_export::screens.exports.columns.rows') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('import_export::screens.exports.columns.expires_at') }}</th>
                    <th scope="col" class="px-4 py-3 text-end">{{ __('import_export::screens.exports.columns.actions') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($exports as $export)
                <tr>
                    <td class="font-medium text-ink"><bdi dir="ltr">{{ $export->export_type }}</bdi></td>
                    <td class="text-ink-muted"><bdi dir="ltr">{{ strtoupper($export->format->value) }}</bdi></td>
                    <td>
                        <x-ui.status-pill :status="$export->isExpired() ? \Modules\ImportExport\Enums\ExportJobStatus::Expired : $export->status" />
                    </td>
                    <td>{{ $export->row_count !== null ? $export->row_count : '—' }}</td>
                    <td class="text-ink-muted">
                        @if ($export->expires_at)
                            <x-ui.date :value="$export->expires_at" format="datetime" />
                        @else
                            —
                        @endif
                    </td>
                    <td class="text-end">
                        @if ($export->isDownloadable() && auth()->user()?->can('download', $export))
                            <x-ui.button :href="route('app.import_export.export_jobs.download', $export)" size="sm" variant="secondary" icon="download">
                                {{ __('import_export::screens.exports.download') }}
                            </x-ui.button>
                        @elseif ($export->isExpired())
                            <span class="text-xs text-ink-muted">{{ __('import_export::screens.exports.expired_label') }}</span>
                        @else
                            <span class="text-xs text-ink-muted">—</span>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <div class="mt-4">{{ $exports->links() }}</div>
    @endif
@endcomponent
