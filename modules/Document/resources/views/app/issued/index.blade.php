@component('layouts.app', ['title' => __('document::screens.issued.title')])
    <x-ui.page-header :title="__('document::screens.issued.title')" :subtitle="__('document::screens.issued.subtitle')">
        <x-slot:actions>
            @can('viewAny', \Modules\Document\Models\DocumentTemplate::class)
                <x-ui.button :href="route('app.document.templates.index')" variant="secondary" icon="settings">
                    {{ __('document::screens.templates.title') }}
                </x-ui.button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    @if (session('status'))
        <x-ui.alert tone="success" class="mb-4">{{ session('status') }}</x-ui.alert>
    @endif

    <form method="get" class="mb-6 flex flex-wrap items-end gap-3">
        <x-ui.field :label="__('document::screens.issued.filter_serial')" for="filter_serial" class="w-full sm:w-48">
            <x-ui.input id="filter_serial" name="serial" :value="$filters['serial']" />
        </x-ui.field>

        <x-ui.field :label="__('document::screens.issued.filter_type')" for="filter_document_type" class="w-full sm:w-44">
            <select id="filter_document_type" name="document_type" class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                <option value="">{{ __('document::screens.issued.all_types') }}</option>
                @foreach ($types as $type)
                    <option value="{{ $type->key() }}" @selected($filters['document_type'] === $type->key())>
                        {{ __($type->labelKey()) }}
                    </option>
                @endforeach
            </select>
        </x-ui.field>

        <x-ui.field :label="__('document::screens.issued.filter_status')" for="filter_status" class="w-full sm:w-40">
            <select id="filter_status" name="status" class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                <option value="">{{ __('document::screens.issued.all_statuses') }}</option>
                @foreach (\Modules\Document\Enums\IssuedDocumentStatus::cases() as $statusCase)
                    <option value="{{ $statusCase->value }}" @selected($filters['status'] === $statusCase->value)>
                        {{ $statusCase->label() }}
                    </option>
                @endforeach
            </select>
        </x-ui.field>

        <div class="flex shrink-0 items-center gap-2">
            <x-ui.button type="submit" variant="primary" icon="search" class="whitespace-nowrap">{{ __('ui.search') }}</x-ui.button>
            <x-ui.button :href="route('app.document.issued.index')" variant="ghost" class="whitespace-nowrap">{{ __('ui.clear_filters') }}</x-ui.button>
        </div>
    </form>

    @if ($documents->isEmpty())
        <x-ui.empty-state
            :title="__('document::screens.issued.empty_title')"
            :body="__('document::screens.issued.empty_body')"
        />
    @else
        <x-ui.table :caption="__('document::screens.issued.title')">
            <x-slot:head>
                <tr>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('document::screens.issued.serial_no') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('document::screens.issued.document_type') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('document::screens.issued.subject') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('document::screens.issued.verification_code') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('document::screens.issued.issued_by') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('document::screens.issued.issued_at') }}</th>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('document::screens.issued.status') }}</th>
                    <th scope="col" class="px-4 py-3 text-end">{{ __('ui.actions') }}</th>
                </tr>
            </x-slot:head>
            @foreach ($documents as $doc)
                @php
                    $typeObj = $types[$doc->document_type] ?? null;
                    $typeLabel = $typeObj ? __($typeObj->labelKey()) : $doc->document_type;
                @endphp
                <tr>
                    <td class="text-xs font-medium text-ink whitespace-nowrap"><bdi dir="ltr" class="tabular-nums">{{ $doc->serial_no }}</bdi></td>
                    <td class="text-xs">{{ $typeLabel }}</td>
                    <td class="text-xs">{{ $doc->holderName() }}</td>
                    <td class="text-xs whitespace-nowrap"><bdi dir="ltr" class="tabular-nums text-ink-muted">{{ $doc->maskedVerificationCode() }}</bdi></td>
                    <td class="text-xs">{{ $doc->issuer?->name ?? '—' }}</td>
                    <td class="text-xs"><x-ui.date :value="$doc->issued_at" :with-time="true" /></td>
                    <td><x-ui.status-pill :status="$doc->status" /></td>
                    <td class="text-end">
                        <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                            <x-ui.button :href="route('app.document.issued.show', $doc)" variant="ghost" size="sm">
                                {{ __('document::screens.issued.view') }}
                            </x-ui.button>
                            @if ($doc->status === \Modules\Document\Enums\IssuedDocumentStatus::Issued && (auth()->user()?->can('issue', $doc) || auth()->user()?->can('manage', $doc)))
                                <x-ui.button :href="route('app.document.issued.manage', $doc)" variant="secondary" size="sm">
                                    {{ __('document::screens.issued.manage') }}
                                </x-ui.button>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <div class="mt-4">{{ $documents->links() }}</div>
    @endif
@endcomponent
