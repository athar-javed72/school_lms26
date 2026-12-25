@component('layouts.app', ['title' => __('document::screens.issued.detail_title')])
    <x-ui.page-header :title="$document->serial_no" :subtitle="$documentType ? __($documentType->labelKey()) : $document->document_type">
        <x-slot:actions>
            <x-ui.button :href="route('app.document.issued.index')" variant="secondary">
                {{ __('document::screens.issued.back_to_register') }}
            </x-ui.button>
            @if ($document->status === \Modules\Document\Enums\IssuedDocumentStatus::Issued && (auth()->user()?->can('issue', $document) || auth()->user()?->can('manage', $document)))
                <x-ui.button :href="route('app.document.issued.manage', $document)" variant="secondary">
                    {{ __('document::screens.issued.manage') }}
                </x-ui.button>
            @endif
            @can('download', $document)
                <x-ui.button :href="route('app.document.issued.download', $document)" variant="primary" icon="download">
                    {{ __('document::screens.issued.download_pdf') }}
                </x-ui.button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    @if (session('status'))
        <x-ui.alert tone="success" class="mb-4">{{ session('status') }}</x-ui.alert>
    @endif

    @if (session('error'))
        <x-ui.alert tone="danger" class="mb-4">{{ session('error') }}</x-ui.alert>
    @endif

    <div class="grid gap-6 lg:grid-cols-2">
        <x-ui.card class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-base font-semibold text-ink">{{ __('document::screens.issued.details_section') }}</h2>
                <x-ui.status-pill :status="$document->status" />
            </div>

            <dl class="grid gap-3 sm:grid-cols-2 text-sm">
                <div>
                    <dt class="text-xs text-ink-muted">{{ __('document::screens.issued.serial_no') }}</dt>
                    <dd class="mt-0.5 font-medium text-ink"><bdi dir="ltr" class="tabular-nums">{{ $document->serial_no }}</bdi></dd>
                </div>
                <div>
                    <dt class="text-xs text-ink-muted">{{ __('document::screens.issued.verification_code') }}</dt>
                    <dd class="mt-0.5 font-medium text-ink"><bdi dir="ltr" class="tabular-nums">{{ $document->verification_code }}</bdi></dd>
                </div>
                <div>
                    <dt class="text-xs text-ink-muted">{{ __('document::screens.issued.subject') }}</dt>
                    <dd class="mt-0.5 font-medium text-ink">{{ $document->holderName() }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-ink-muted">{{ __('document::screens.issued.issued_by') }}</dt>
                    <dd class="mt-0.5 font-medium text-ink">{{ $document->issuer?->name ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-ink-muted">{{ __('document::screens.issued.issued_at') }}</dt>
                    <dd class="mt-0.5 font-medium text-ink"><x-ui.date :value="$document->issued_at" :with-time="true" /></dd>
                </div>
                <div>
                    <dt class="text-xs text-ink-muted">{{ __('document::screens.issued.reprint_count') }}</dt>
                    <dd class="mt-0.5 font-medium text-ink">@number($document->reprint_count)</dd>
                </div>
                <div>
                    <dt class="text-xs text-ink-muted">{{ __('document::screens.templates.version') }}</dt>
                    <dd class="mt-0.5 font-medium text-ink"><bdi dir="ltr">v{{ $document->template_version }}</bdi></dd>
                </div>
                @if ($document->supersededBy)
                    <div>
                        <dt class="text-xs text-ink-muted">{{ __('document::screens.issued.superseded_by') }}</dt>
                        <dd class="mt-0.5 font-medium text-primary-text">
                            <a href="{{ route('app.document.issued.show', $document->supersededBy) }}" class="underline">
                                <bdi dir="ltr">{{ $document->supersededBy->serial_no }}</bdi>
                            </a>
                        </dd>
                    </div>
                @endif
            </dl>

            @if ($document->status === \Modules\Document\Enums\IssuedDocumentStatus::Revoked)
                <x-ui.alert tone="danger">
                    <p class="font-medium">{{ __('document::screens.issued.revoked_notice') }}</p>
                    @if ($document->revoked_reason)
                        <p class="mt-1 text-xs">{{ $document->revoked_reason }}</p>
                    @endif
                </x-ui.alert>
            @endif

            <div class="flex flex-wrap gap-2 border-t border-border pt-4">
                <form method="post" action="{{ route('app.document.issued.reprint', $document) }}" target="_blank" rel="noopener">
                    @csrf
                    <x-ui.button type="submit" variant="secondary" icon="printer">
                        {{ __('document::screens.issued.reprint_snapshot') }}
                    </x-ui.button>
                </form>
            </div>
        </x-ui.card>

        <x-ui.card class="space-y-3">
            <h2 class="text-base font-semibold text-ink">{{ __('document::screens.issued.snapshot_section') }}</h2>
            <p class="text-xs text-ink-muted">{{ __('document::screens.issued.snapshot_immutable_note') }}</p>

            @php
                $fields = is_array($document->content_snapshot['fields'] ?? null) ? $document->content_snapshot['fields'] : [];
            @endphp

            @if ($fields === [])
                <x-ui.empty-state :title="__('document::screens.issued.no_snapshot_fields')" />
            @else
                <dl class="divide-y divide-border text-sm">
                    @foreach ($fields as $key => $value)
                        <div class="flex flex-wrap justify-between gap-2 py-2">
                            <dt class="text-ink-muted">{{ ucfirst(str_replace('_', ' ', (string) $key)) }}</dt>
                            <dd class="font-medium text-ink">{{ is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE) }}</dd>
                        </div>
                    @endforeach
                </dl>
            @endif
        </x-ui.card>
    </div>
@endcomponent
