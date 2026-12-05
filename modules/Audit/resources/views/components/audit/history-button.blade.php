@props(['type', 'record'])
<a
    href="{{ route('app.audit.record_history.show', ['type' => $type, 'record' => $record]) }}"
    class="inline-flex min-h-11 items-center gap-2 text-sm text-primary-text md:min-h-10"
>
    <x-ui.icon name="shield" size="size-4" />
    <span>{{ __('audit::screens.history.open') }}</span>
</a>
