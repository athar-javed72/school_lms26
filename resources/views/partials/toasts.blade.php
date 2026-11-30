<div
    x-data="toast"
    role="region"
    aria-live="polite"
    aria-atomic="true"
    class="pointer-events-none fixed bottom-20 end-4 z-70 flex w-full max-w-sm flex-col gap-2 px-4 sm:bottom-4 sm:px-0"
>
    @if (request()->hasSession())
        @if (session()->has('success'))
            <x-ui.toast tone="success" :message="session('success')" />
        @endif

        @if (session()->has('error'))
            <x-ui.toast tone="danger" :message="session('error')" />
        @endif

        @if (session()->has('warning'))
            <x-ui.toast tone="warning" :message="session('warning')" />
        @endif

        @if (session()->has('info'))
            <x-ui.toast tone="info" :message="session('info')" />
        @endif
    @endif

    <template x-for="item in items" x-bind:key="item.id">
        <div
            x-bind:data-toast-id="item.id"
            class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-lg border border-border bg-surface-raised p-4 text-sm text-ink shadow-lg"
            role="status"
        >
            <div class="min-w-0 flex-1">
                <p class="font-semibold" x-show="item.title" x-text="item.title"></p>
                <p x-text="item.message"></p>
            </div>
            <button
                type="button"
                x-on:click="dismissFromTrigger"
                class="inline-flex size-8 items-center justify-center rounded-md text-ink-muted hover:bg-surface-muted hover:text-ink"
                aria-label="{{ __('ui.dismiss') }}"
            >
                <x-ui.icon name="x" size="size-4" />
            </button>
        </div>
    </template>
</div>
