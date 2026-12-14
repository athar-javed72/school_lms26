@props([
    'actions' => [],
])

<ol {{ $attributes->merge(['class' => 'space-y-3 border-s border-border ps-4']) }}>
    @forelse ($actions as $action)
        <li class="relative">
            <span class="absolute -start-[1.35rem] top-1 size-2.5 rounded-full bg-accent-600"></span>
            <div class="text-sm text-ink">
                <span class="font-medium">{{ $action->action->label() }}</span>
                @if ($action->actor)
                    — {{ $action->actor->name }}
                @endif
                @if ($action->onBehalfOf)
                    <span class="text-ink-muted">({{ __('approval::screens.delegations.delegate') }} {{ $action->onBehalfOf->name }})</span>
                @endif
            </div>
            @if ($action->comment)
                <p class="mt-1 text-sm text-ink-muted">{{ $action->comment }}</p>
            @endif
            <p class="mt-1 text-xs text-ink-muted">
                <x-ui.date :value="$action->created_at" />
            </p>
        </li>
    @empty
        <li class="text-sm text-ink-muted">—</li>
    @endforelse
</ol>
