@props([
    'exportType',
    'filters' => [],
    'action' => null,
    'formats' => ['xlsx', 'csv'],
    'permission' => null,
    'label' => null,
    'title' => null,
])

@php
    $exportUser = auth()->user();
    $exportChecker = app(\Modules\Core\Contracts\Authorization\PermissionChecker::class);
    $canExport = $exportUser !== null && (
        $permission === null || $permission === '' || $exportChecker->can($exportUser, $permission)
    );
    $targetUrl = $action ?? route('app.import_export.export_jobs.store');
    $cleanFilters = [];
    foreach ((is_array($filters) ? $filters : []) as $fKey => $fVal) {
        if (is_string($fKey) && is_scalar($fVal) && trim((string) $fVal) !== '') {
            $cleanFilters[$fKey] = trim((string) $fVal);
        }
    }
    $fieldId = 'export_format_'.str_replace(['.', '-'], '_', (string) $exportType);
@endphp

@if ($canExport)
    <div
        x-data="importExportButton"
        data-action="{{ $targetUrl }}"
        data-recent-url="{{ route('app.import_export.export_jobs.recent') }}"
        data-export-type="{{ $exportType }}"
        data-filters="{{ json_encode($cleanFilters, JSON_UNESCAPED_UNICODE) }}"
        data-queued-text="{{ __('import_export::screens.exports.queued_inline') }}"
        data-error-text="{{ __('import_export::screens.exports.error_inline') }}"
        x-on:keydown.escape.window="close"
        class="inline-block"
    >
        <x-ui.button type="button" variant="secondary" icon="download" x-on:click="show">
            {{ $label ?? __('import_export::screens.exports.export_button') }}
        </x-ui.button>

        <div
            x-show="open"
            x-cloak
            x-trap.inert.noscroll="open"
            class="fixed inset-0 z-60 flex justify-end"
            role="dialog"
            aria-modal="true"
            aria-label="{{ $title ?? __('import_export::screens.exports.drawer_title') }}"
        >
            <div class="fixed inset-0 bg-overlay" x-on:click="close" aria-hidden="true"></div>

            <div class="relative z-10 flex h-full w-full max-w-md flex-col border-s border-border bg-surface shadow-lg">
                <header class="flex items-center justify-between gap-3 border-b border-border px-5 py-4">
                    <h2 class="text-lg font-semibold text-ink">
                        {{ $title ?? __('import_export::screens.exports.drawer_title') }}
                    </h2>
                    <button
                        type="button"
                        x-on:click="close"
                        class="inline-flex size-10 items-center justify-center rounded-md text-ink-muted hover:bg-surface-muted hover:text-ink"
                        aria-label="{{ __('ui.close') }}"
                    >
                        <x-ui.icon name="x" size="size-5" />
                    </button>
                </header>

                <div class="flex-1 space-y-6 overflow-y-auto px-5 py-4">
                    <p class="text-sm text-ink-muted">
                        {{ __('import_export::screens.exports.security_note') }}
                    </p>

                    <div class="space-y-4">
                        <x-ui.field :label="__('import_export::screens.exports.format_label')" :for="$fieldId">
                            <select
                                id="{{ $fieldId }}"
                                name="format"
                                x-model="format"
                                class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink"
                            >
                                @foreach ($formats as $fmt)
                                    <option value="{{ $fmt }}">{{ __("import_export::enums.export_format.{$fmt}") }}</option>
                                @endforeach
                            </select>
                        </x-ui.field>

                        <x-ui.button type="button" variant="primary" x-on:click="submit" x-bind:disabled="submitting">
                            {{ __('import_export::screens.exports.queue_button') }}
                        </x-ui.button>

                        <div x-show="hasMessage" x-cloak class="rounded-md border border-success-border bg-success-tint px-3 py-2 text-sm text-success-on-tint" x-text="message"></div>
                        <div x-show="hasError" x-cloak class="rounded-md border border-danger-border bg-danger-tint px-3 py-2 text-sm text-danger-on-tint" x-text="error"></div>
                    </div>

                    <div class="border-t border-border pt-4">
                        <div class="mb-3 flex items-center justify-between gap-2">
                            <h3 class="text-sm font-semibold text-ink">{{ __('import_export::screens.exports.recent_title') }}</h3>
                            <a href="{{ route('app.import_export.export_jobs.index') }}" class="text-xs font-medium text-primary-text hover:underline">
                                {{ __('import_export::screens.exports.view_all') }}
                            </a>
                        </div>

                        <p x-show="loading" x-cloak class="text-sm text-ink-muted">{{ __('import_export::screens.exports.loading') }}</p>

                        <ul x-show="hasItems" x-cloak class="divide-y divide-border rounded-md border border-border">
                            <template x-for="item in items" :key="item.uuid">
                                <li class="flex items-center justify-between gap-3 px-3 py-2.5 text-sm">
                                    <div class="min-w-0">
                                        <p class="truncate font-medium text-ink">
                                            <bdi dir="ltr" x-text="item.export_type"></bdi>
                                            <span class="ms-1 text-xs text-ink-muted" x-text="item.format"></span>
                                        </p>
                                        <p class="text-xs text-ink-muted" x-text="item.status_label"></p>
                                    </div>
                                    <a
                                        x-show="item.downloadable"
                                        x-bind:href="item.download_url"
                                        class="shrink-0 text-xs font-semibold text-primary-text hover:underline"
                                    >
                                        {{ __('import_export::screens.exports.download') }}
                                    </a>
                                </li>
                            </template>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endif
