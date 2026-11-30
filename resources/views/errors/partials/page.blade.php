@php
    $resolvedCorrelationId = $correlationId ?? request()->attributes->get('correlation_id');
    $resolvedMessage = $status === 500
        ? __('ui.errors.500_body')
        : ($message ?? __("ui.errors.{$status}_body"));
@endphp

@component('layouts.public', ['title' => __("ui.errors.{$status}_title")])
    <div class="mx-auto my-12 max-w-lg">
        <x-ui.card>
            <div class="space-y-4 text-center py-4">
                <div class="mx-auto inline-flex size-12 items-center justify-center rounded-full {{ $status >= 500 ? 'bg-danger-tint text-danger-on-tint' : 'bg-warning-tint text-warning-on-tint' }}">
                    <x-ui.icon :name="$status >= 500 ? 'x-circle' : 'alert-triangle'" size="size-6" />
                </div>

                <div>
                    <x-ui.badge :tone="$status >= 500 ? 'danger' : 'warning'">@number($status)</x-ui.badge>
                    <h1 class="mt-2 text-xl font-semibold text-ink">
                        {{ __("ui.errors.{$status}_title") }}
                    </h1>
                    <p class="mt-2 text-sm text-ink-muted">
                        {{ $resolvedMessage }}
                    </p>
                </div>

                @if ($resolvedCorrelationId)
                    <div class="rounded-md border border-border bg-surface-muted px-3 py-2 text-xs text-ink-muted">
                        <span>{{ __('ui.correlation_id') }}:</span>
                        <bdi dir="ltr" class="font-mono font-medium text-ink">{{ $resolvedCorrelationId }}</bdi>
                    </div>
                @endif

                <div class="pt-2">
                    <x-ui.button variant="secondary" href="/">
                        {{ __('ui.back_to_home') }}
                    </x-ui.button>
                </div>
            </div>
        </x-ui.card>
    </div>
@endcomponent
