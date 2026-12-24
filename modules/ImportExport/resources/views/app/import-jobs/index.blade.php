@component('layouts.app', ['title' => __('import_export::screens.history.title')])
    <x-ui.page-header :title="__('import_export::screens.history.title')">
        <x-slot:actions>
            <x-ui.button :href="route('app.import_export.mappings.index')" variant="secondary">
                {{ __('import_export::screens.history.saved_mappings') }}
            </x-ui.button>
            @can('create', \Modules\ImportExport\Models\ImportJob::class)
                <x-ui.button :href="route('app.import_export.import_jobs.create')" variant="primary" icon="upload">
                    {{ __('import_export::screens.history.new_import') }}
                </x-ui.button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <form method="get" class="mb-6 grid gap-3 sm:grid-cols-3">
        <x-ui.field :label="__('import_export::screens.history.filter_type')" for="filter_type">
            <select id="filter_type" name="type" class="min-h-11 w-full rounded-md border border-border bg-surface px-3 py-2 text-sm text-ink">
                <option value="">{{ __('import_export::screens.history.all') }}</option>
                @foreach ($types as $def)
                    <option value="{{ $def->key() }}" @selected(($filters['type'] ?? '') === $def->key())>
                        {{ __($def->labelKey()) }}
                    </option>
                @endforeach
            </select>
        </x-ui.field>

        <x-ui.field :label="__('import_export::screens.history.filter_status')" for="filter_status">
            <select id="filter_status" name="status" class="min-h-11 w-full rounded-md border border-border bg-surface px-3 py-2 text-sm text-ink">
                <option value="">{{ __('import_export::screens.history.all') }}</option>
                @foreach ($statuses as $st)
                    <option value="{{ $st->value }}" @selected(($filters['status'] ?? '') === $st->value)>
                        {{ $st->label() }}
                    </option>
                @endforeach
            </select>
        </x-ui.field>

        <div class="flex items-end">
            <x-ui.button type="submit" variant="secondary">{{ __('import_export::screens.history.apply_filters') }}</x-ui.button>
        </div>
    </form>

    @if ($jobs->isEmpty())
        <x-ui.empty-state :title="__('import_export::screens.history.empty')" />
    @else
        <x-ui.table :caption="__('import_export::screens.history.title')">
            <x-slot:head>
                <tr>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('import_export::screens.history.columns.type') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('import_export::screens.history.columns.file') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('import_export::screens.history.columns.status') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('import_export::screens.history.columns.rows') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('import_export::screens.history.columns.imported') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('import_export::screens.history.columns.errors') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('import_export::screens.history.columns.user') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('import_export::screens.history.columns.when') }}</th>
                    <th scope="col" class="px-4 py-3 text-end">{{ __('import_export::screens.history.columns.actions') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($jobs as $job)
                <tr>
                    <td class="font-medium text-ink"><bdi dir="ltr">{{ $job->import_type }}</bdi></td>
                    <td class="max-w-[200px] truncate text-ink-muted">{{ $job->storedFile?->original_name ?? '—' }}</td>
                    <td><x-ui.status-pill :status="$job->status" /></td>
                    <td>@number($job->total_rows)</td>
                    <td>@number($job->imported_rows)</td>
                    <td>@number($job->error_rows)</td>
                    <td class="text-ink-muted">{{ $job->user?->name ?? '—' }}</td>
                    <td class="text-ink-muted"><x-ui.date :value="$job->created_at" format="datetime" /></td>
                    <td class="text-end">
                        <x-ui.button :href="route('app.import_export.import_jobs.show', $job)" size="sm" variant="ghost">
                            {{ __('import_export::screens.history.view') }}
                        </x-ui.button>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <div class="mt-4">{{ $jobs->links() }}</div>
    @endif
@endcomponent
