@component('layouts.app', ['title' => __('core::screens.bulk.show')])
    <x-ui.page-header :title="__('core::screens.bulk.show')" />
    <div
        class="grid max-w-xl gap-3"
        x-data="coreBulkProgress"
        data-url="{{ route('app.core.bulk_operations.progress', $operation->uuid) }}"
        data-status="{{ $operation->status->value }}"
        data-processed="{{ $operation->processed_items }}"
        data-total="{{ $operation->total_items }}"
        data-failed="{{ $operation->failed_items }}"
    >
        <p class="text-sm">{{ __('core::screens.bulk.status') }}: <span x-text="status"></span></p>
        <p class="text-sm">{{ __('core::screens.bulk.progress') }}: <bdi dir="ltr" x-text="processed + '/' + total"></bdi></p>
        <p class="text-sm">{{ __('core::screens.bulk.failed') }}: <bdi dir="ltr" x-text="failed"></bdi></p>
        <p class="text-sm text-ink-muted" x-show="loading">{{ __('core::screens.bulk.loading') }}</p>
        @if ($operation->result_file_id)
            <p class="text-sm">{{ __('core::screens.bulk.result') }} <bdi dir="ltr">{{ $operation->result_file_id }}</bdi></p>
        @endif
    </div>
@endcomponent
