@component('layouts.app', ['title' => __('import_export::screens.mappings.title')])
    <x-ui.page-header :title="__('import_export::screens.mappings.title')">
        <x-slot:actions>
            <x-ui.button :href="route('app.import_export.import_jobs.create')" variant="primary" icon="upload">
                {{ __('import_export::screens.history.new_import') }}
            </x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($mappings->isEmpty())
        <x-ui.empty-state :title="__('import_export::screens.mappings.empty')" />
    @else
        <x-ui.table :caption="__('import_export::screens.mappings.title')">
            <x-slot:head>
                <tr>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('import_export::screens.mappings.type') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('import_export::screens.mappings.name') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('import_export::screens.mappings.columns') }}</th>
                    <th scope="col" class="px-4 py-3 text-end">{{ __('ui.actions') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($mappings as $mapping)
                <tr>
                    <td class="text-ink-muted"><bdi dir="ltr">{{ $mapping->import_type }}</bdi></td>
                    <td>
                        <form method="post" action="{{ route('app.import_export.mappings.update', $mapping) }}" class="flex flex-wrap items-center gap-2">
                            @csrf
                            @method('PUT')
                            <label for="mapping_name_{{ $mapping->uuid }}" class="sr-only">{{ __('import_export::screens.mappings.name') }}</label>
                            <x-ui.input id="mapping_name_{{ $mapping->uuid }}" name="name" :value="$mapping->name" class="max-w-xs" />
                            <x-ui.button type="submit" size="sm" variant="secondary">{{ __('import_export::screens.mappings.rename') }}</x-ui.button>
                        </form>
                    </td>
                    <td class="text-xs text-ink-muted">@number(count($mapping->mapping))</td>
                    <td class="text-end">
                        <form method="post" action="{{ route('app.import_export.mappings.destroy', $mapping) }}" class="inline">
                            @csrf
                            @method('DELETE')
                            <x-ui.button type="submit" size="sm" variant="danger">{{ __('import_export::screens.mappings.delete') }}</x-ui.button>
                        </form>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <div class="mt-4">{{ $mappings->links() }}</div>
    @endif
@endcomponent
