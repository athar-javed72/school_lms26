@component('layouts.app', ['title' => __('audit::screens.export.title')])
    <x-ui.page-header :title="__('audit::screens.export.title')" />

    <x-ui.card class="max-w-xl">
        <p class="text-sm text-ink">{{ __('audit::screens.export.description') }}</p>
        <x-ui.alert tone="info" class="mt-4">
            {{ __('audit::screens.export.masking_notice') }}
        </x-ui.alert>

        <form method="post" action="{{ route('app.audit.logs.export') }}" class="mt-5 space-y-4">
            @csrf
            @foreach ($filters as $filterKey => $filterValue)
                @if (is_scalar($filterValue) && trim((string) $filterValue) !== '')
                    <input type="hidden" name="{{ $filterKey }}" value="{{ $filterValue }}">
                @endif
            @endforeach

            <x-ui.field :label="__('audit::screens.export.format')" for="format">
                <select id="format" name="format" class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                    <option value="xlsx">{{ __('import_export::enums.export_format.xlsx') }}</option>
                    <option value="csv">{{ __('import_export::enums.export_format.csv') }}</option>
                </select>
            </x-ui.field>

            <div class="flex flex-wrap items-center gap-3">
                <x-ui.button type="submit" variant="primary" icon="download">
                    {{ __('audit::screens.export.submit') }}
                </x-ui.button>
                <x-ui.button :href="route('app.audit.logs.index', $filters)" variant="ghost">
                    {{ __('audit::screens.export.cancel') }}
                </x-ui.button>
            </div>
        </form>
    </x-ui.card>
@endcomponent
