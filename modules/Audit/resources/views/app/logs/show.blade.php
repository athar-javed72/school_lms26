@component('layouts.app', ['title' => __('audit::screens.logs.title')])
    <x-ui.page-header :title="__('audit::screens.logs.title')" />
    <dl class="grid max-w-3xl gap-4 text-sm">
        <div>
            <dt class="text-ink-muted">{{ __('audit::screens.logs.action') }}</dt>
            <dd><bdi dir="ltr">{{ $entry->action }}</bdi></dd>
        </div>
        <div>
            <dt class="text-ink-muted">{{ __('audit::screens.logs.reason') }}</dt>
            <dd>{{ $entry->reason ?: '—' }}</dd>
        </div>
        <div>
            <dt class="text-ink-muted">{{ __('audit::screens.logs.before') }}</dt>
            <dd><pre class="whitespace-pre-wrap text-sm">{{ json_encode($entry->old_values, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre></dd>
        </div>
        <div>
            <dt class="text-ink-muted">{{ __('audit::screens.logs.after') }}</dt>
            <dd><pre class="whitespace-pre-wrap text-sm">{{ json_encode($entry->new_values, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre></dd>
        </div>
        <div>
            <dt class="text-ink-muted">{{ __('audit::screens.logs.ip') }}</dt>
            <dd><bdi dir="ltr">{{ $entry->ip_address }}</bdi></dd>
        </div>
        <div>
            <dt class="text-ink-muted">{{ __('audit::screens.logs.agent') }}</dt>
            <dd>{{ $entry->user_agent }}</dd>
        </div>
        <div>
            <dt class="text-ink-muted">{{ __('audit::screens.logs.correlation') }}</dt>
            <dd><bdi dir="ltr">{{ $entry->correlation_id }}</bdi></dd>
        </div>
    </dl>
@endcomponent
