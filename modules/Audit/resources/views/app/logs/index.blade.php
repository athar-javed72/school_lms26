@component('layouts.app', ['title' => __('audit::screens.logs.title')])
    <x-ui.page-header :title="__('audit::screens.logs.title')">
        <x-slot:actions>
            <x-import-export.export-button
                export-type="audit_log"
                :action="route('app.audit.logs.export')"
                :filters="$filters"
                permission="audit.log.export"
                :title="__('audit::screens.export.title')"
            />
        </x-slot:actions>
    </x-ui.page-header>
    <form method="get" class="mb-6 grid gap-3 md:grid-cols-3">
        <x-ui.field :label="__('audit::screens.logs.user')" for="user">
            <x-ui.input id="user" name="user" :value="$filters['user'] ?? ''" />
        </x-ui.field>
        <x-ui.field :label="__('audit::screens.logs.module')" for="module">
            <x-ui.input id="module" name="module" :value="$filters['module'] ?? ''" />
        </x-ui.field>
        <x-ui.field :label="__('audit::screens.logs.action')" for="action">
            <x-ui.input id="action" name="action" :value="$filters['action'] ?? ''" />
        </x-ui.field>
        <x-ui.field :label="__('audit::screens.logs.record')" for="record">
            <x-ui.input id="record" name="record" :value="$filters['record'] ?? ''" />
        </x-ui.field>
        <x-ui.field :label="__('audit::screens.logs.from')" for="from">
            <x-ui.input id="from" name="from" type="date" :value="$filters['from'] ?? ''" />
        </x-ui.field>
        <x-ui.field :label="__('audit::screens.logs.to')" for="to">
            <x-ui.input id="to" name="to" type="date" :value="$filters['to'] ?? ''" />
        </x-ui.field>
        <x-ui.field :label="__('audit::screens.logs.ip')" for="ip">
            <x-ui.input id="ip" name="ip" :value="$filters['ip'] ?? ''" />
        </x-ui.field>
        <div class="flex items-end">
            <x-ui.button type="submit">{{ __('audit::screens.logs.filter') }}</x-ui.button>
        </div>
    </form>
    @if ($logs->isEmpty())
        <x-ui.empty-state :title="__('audit::screens.logs.empty')" />
    @else
        <x-ui.table>
            <x-slot:head>
                <tr>
                    <th class="px-3 py-2 text-start">{{ __('audit::screens.logs.when') }}</th>
                    <th class="px-3 py-2 text-start">{{ __('audit::screens.logs.action') }}</th>
                    <th class="px-3 py-2 text-start">{{ __('audit::screens.logs.module') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($logs as $log)
                <tr>
                    <td><x-ui.date :value="$log->created_at" format="datetime" /></td>
                    <td>
                        @if ($log->uuid)
                            <a class="text-primary-text" href="{{ route('app.audit.logs.show', $log->uuid) }}"><bdi dir="ltr">{{ $log->action }}</bdi></a>
                        @else
                            <bdi dir="ltr">{{ $log->action }}</bdi>
                        @endif
                    </td>
                    <td>{{ $log->module }}</td>
                    <td>{{ json_encode($log->new_values, JSON_UNESCAPED_UNICODE) }}</td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif
@endcomponent
