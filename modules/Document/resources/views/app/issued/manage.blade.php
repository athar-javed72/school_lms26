@component('layouts.app', ['title' => __('document::screens.manage.title')])
    <x-ui.page-header :title="__('document::screens.manage.title').' — '.$document->serial_no" :subtitle="$documentType ? __($documentType->labelKey()) : $document->document_type">
        <x-slot:actions>
            <x-ui.button :href="route('app.document.issued.show', $document)" variant="secondary">
                {{ __('document::screens.manage.back_to_detail') }}
            </x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if (session('error'))
        <x-ui.alert tone="danger" class="mb-4">{{ session('error') }}</x-ui.alert>
    @endif

    @if ($errors->any())
        <x-ui.alert tone="danger" class="mb-4">{{ $errors->first() }}</x-ui.alert>
    @endif

    <x-ui.card class="mb-6">
        <dl class="grid gap-3 sm:grid-cols-4 text-sm">
            <div>
                <dt class="text-xs text-ink-muted">{{ __('document::screens.issued.serial_no') }}</dt>
                <dd class="mt-0.5 font-medium text-ink"><bdi dir="ltr" class="tabular-nums">{{ $document->serial_no }}</bdi></dd>
            </div>
            <div>
                <dt class="text-xs text-ink-muted">{{ __('document::screens.issued.subject') }}</dt>
                <dd class="mt-0.5 font-medium text-ink">{{ $document->holderName() }}</dd>
            </div>
            <div>
                <dt class="text-xs text-ink-muted">{{ __('document::screens.issued.issued_at') }}</dt>
                <dd class="mt-0.5 font-medium text-ink"><x-ui.date :value="$document->issued_at" :with-time="true" /></dd>
            </div>
            <div>
                <dt class="text-xs text-ink-muted">{{ __('document::screens.issued.status') }}</dt>
                <dd class="mt-1"><x-ui.status-pill :status="$document->status" /></dd>
            </div>
        </dl>
    </x-ui.card>

    @if ($document->status !== \Modules\Document\Enums\IssuedDocumentStatus::Issued)
        <x-ui.alert tone="warning">{{ __('document::screens.manage.already_final') }}</x-ui.alert>
    @else
        <div class="grid gap-6 lg:grid-cols-2">
            @can('issue', $document)
                <x-ui.card class="space-y-4">
                    <div>
                        <h2 class="text-base font-semibold leading-relaxed text-ink">{{ __('document::screens.manage.reissue_title') }}</h2>
                        <p class="mt-2 text-sm leading-relaxed text-ink-muted">{{ __('document::screens.manage.reissue_description') }}</p>
                    </div>

                    <form method="post" action="{{ route('app.document.issued.reissue', $document) }}" class="space-y-4">
                        @csrf
                        <x-ui.field :label="__('ui.reason')" for="reissue_reason" :required="true" :help="__('ui.reason_hint', ['min' => 10])">
                            <textarea
                                id="reissue_reason"
                                name="reason"
                                rows="3"
                                required
                                minlength="10"
                                maxlength="255"
                                class="w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                            >{{ old('reason') }}</textarea>
                        </x-ui.field>

                        <x-ui.button type="submit" variant="primary" icon="printer">
                            {{ __('document::screens.manage.reissue_button') }}
                        </x-ui.button>
                    </form>
                </x-ui.card>
            @endcan

            @can('manage', $document)
                <x-ui.card class="space-y-4">
                    <div>
                        <h2 class="text-base font-semibold leading-relaxed text-ink">{{ __('document::screens.manage.revoke_title') }}</h2>
                        <p class="mt-2 text-sm leading-relaxed text-ink-muted">{{ __('document::screens.manage.revoke_description') }}</p>
                    </div>

                    <form method="post" action="{{ route('app.document.issued.revoke', $document) }}" class="space-y-4">
                        @csrf
                        <x-ui.field :label="__('ui.reason')" for="revoke_reason" :required="true" :help="__('ui.reason_hint', ['min' => 10])">
                            <textarea
                                id="revoke_reason"
                                name="reason"
                                rows="3"
                                required
                                minlength="10"
                                maxlength="255"
                                class="w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                            >{{ old('reason') }}</textarea>
                        </x-ui.field>

                        <x-ui.button type="submit" variant="danger" icon="x-circle">
                            {{ __('document::screens.manage.revoke_button') }}
                        </x-ui.button>
                    </form>
                </x-ui.card>
            @endcan
        </div>
    @endif
@endcomponent
