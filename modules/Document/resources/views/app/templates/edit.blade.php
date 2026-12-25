@php
    $header = is_array($options['header'] ?? null) ? $options['header'] : [];
    $footer = is_array($options['footer'] ?? null) ? $options['footer'] : [];
    $fieldsShown = is_array($options['fields_shown'] ?? null) ? $options['fields_shown'] : [];
    $existingSignatures = is_array($options['signatures'] ?? null) ? array_values($options['signatures']) : [];
    $previewLocale = request()->query('preview_locale', $template->locale_mode->value);
    $availableModes = $documentType ? $documentType->supportedLocaleModes() : \Modules\Document\Enums\DocumentLocaleMode::cases();
    $slotCount = max(2, count($existingSignatures));
    $slotCount = min(4, $slotCount);
    if (count($existingSignatures) < 4) {
        $slotCount = max(count($existingSignatures) + 1, 2);
        $slotCount = min(4, $slotCount);
    }
    $previewUrl = route('app.document.templates.preview', ['template' => $template, 'locale_mode' => $previewLocale]);
    $downloadUrl = route('app.document.templates.preview', ['template' => $template, 'locale_mode' => $previewLocale, 'download' => 1]);
@endphp
@component('layouts.app', ['title' => __('document::screens.edit.title')])
    <x-ui.page-header :title="__('document::screens.edit.title').' — '.$template->name" :subtitle="$documentType ? __($documentType->labelKey()) : $template->document_type">
        <x-slot:actions>
            <x-ui.button :href="route('app.document.templates.index')" variant="secondary">
                {{ __('document::screens.edit.back_to_list') }}
            </x-ui.button>
            <x-ui.button :href="$downloadUrl" variant="secondary" icon="download">
                {{ __('document::screens.edit.download_preview') }}
            </x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if (session('status'))
        <x-ui.alert tone="success" class="mb-4">{{ session('status') }}</x-ui.alert>
    @endif

    @if (session('error'))
        <x-ui.alert tone="danger" class="mb-4">{{ session('error') }}</x-ui.alert>
    @endif

    @if ($errors->any())
        <x-ui.alert tone="danger" class="mb-4">{{ $errors->first() }}</x-ui.alert>
    @endif

    <div class="grid gap-6 xl:grid-cols-2">
        <form method="post" action="{{ route('app.document.templates.update', $template) }}" enctype="multipart/form-data" class="space-y-6">
            @csrf
            @method('PUT')

            <x-ui.card class="space-y-4">
                <h2 class="text-base font-semibold text-ink">{{ __('document::screens.edit.general_section') }}</h2>

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field :label="__('document::screens.templates.name')" for="name" :required="true">
                        <x-ui.input id="name" name="name" :value="old('name', $template->name)" required maxlength="150" />
                    </x-ui.field>

                    <x-ui.field :label="__('document::screens.templates.institution')" for="institution_uuid">
                        <select id="institution_uuid" name="institution_uuid" class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                            <option value="">{{ __('document::screens.templates.organization_default') }}</option>
                            @foreach ($institutions as $institution)
                                <option value="{{ $institution->uuid }}" @selected(old('institution_uuid', $template->institution?->uuid) === $institution->uuid)>
                                    {{ app()->getLocale() === 'ur' && $institution->name_ur ? $institution->name_ur : $institution->name }}
                                </option>
                            @endforeach
                        </select>
                    </x-ui.field>

                    <x-ui.field :label="__('document::screens.templates.locale_mode')" for="locale_mode" :required="true">
                        <select id="locale_mode" name="locale_mode" class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                            @foreach ($availableModes as $mode)
                                <option value="{{ $mode->value }}" @selected(old('locale_mode', $template->locale_mode->value) === $mode->value)>
                                    {{ $mode->label() }}
                                </option>
                            @endforeach
                        </select>
                    </x-ui.field>

                    <x-ui.field :label="__('document::screens.templates.paper')" for="paper_size" :required="true">
                        <select id="paper_size" name="paper_size" class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                            @foreach (\Modules\Document\Enums\PdfPaperPreset::cases() as $preset)
                                <option value="{{ $preset->value }}" @selected(old('paper_size', $template->paper_size->value) === $preset->value)>
                                    {{ $preset->label() }}
                                </option>
                            @endforeach
                        </select>
                    </x-ui.field>

                    <x-ui.field :label="__('document::screens.templates.orientation')" for="orientation" :required="true">
                        <select id="orientation" name="orientation" class="min-h-11 w-full rounded-md border border-border-strong bg-surface px-3 py-2 text-sm text-ink">
                            @foreach (\Modules\Document\Enums\DocumentOrientation::cases() as $orient)
                                <option value="{{ $orient->value }}" @selected(old('orientation', $template->orientation->value) === $orient->value)>
                                    {{ $orient->label() }}
                                </option>
                            @endforeach
                        </select>
                    </x-ui.field>

                    <div class="flex items-end pb-2">
                        <label for="is_default" class="inline-flex min-h-11 items-center gap-2 text-sm text-ink">
                            <input id="is_default" type="checkbox" name="is_default" value="1" @checked(old('is_default', $template->is_default)) class="size-4 rounded border-border-strong">
                            <span>{{ __('document::screens.edit.is_default') }}</span>
                        </label>
                    </div>
                </div>
            </x-ui.card>

            <x-ui.card class="space-y-4">
                <h2 class="text-base font-semibold text-ink">{{ __('document::screens.edit.header_section') }}</h2>

                <div class="flex flex-wrap gap-4">
                    <label for="header_show_logo" class="inline-flex min-h-11 items-center gap-2 text-sm text-ink">
                        <input id="header_show_logo" type="checkbox" name="header[show_logo]" value="1" @checked(old('header.show_logo', (bool) ($header['show_logo'] ?? true))) class="size-4 rounded border-border-strong">
                        <span>{{ __('document::screens.edit.show_logo') }}</span>
                    </label>
                    <label for="header_show_address" class="inline-flex min-h-11 items-center gap-2 text-sm text-ink">
                        <input id="header_show_address" type="checkbox" name="header[show_address]" value="1" @checked(old('header.show_address', (bool) ($header['show_address'] ?? true))) class="size-4 rounded border-border-strong">
                        <span>{{ __('document::screens.edit.show_address') }}</span>
                    </label>
                    <label for="header_show_phone" class="inline-flex min-h-11 items-center gap-2 text-sm text-ink">
                        <input id="header_show_phone" type="checkbox" name="header[show_phone]" value="1" @checked(old('header.show_phone', (bool) ($header['show_phone'] ?? true))) class="size-4 rounded border-border-strong">
                        <span>{{ __('document::screens.edit.show_phone') }}</span>
                    </label>
                    <label for="header_use_brand_color" class="inline-flex min-h-11 items-center gap-2 text-sm text-ink">
                        <input id="header_use_brand_color" type="checkbox" name="header[use_brand_color]" value="1" @checked(old('header.use_brand_color', (bool) ($header['use_brand_color'] ?? false))) class="size-4 rounded border-border-strong">
                        <span>{{ __('document::screens.edit.use_brand_color') }}</span>
                    </label>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field :label="__('document::screens.edit.subtitle_en')" for="header_subtitle_en">
                        <x-ui.input id="header_subtitle_en" name="header[subtitle_en]" :value="old('header.subtitle_en', $header['subtitle_en'] ?? '')" maxlength="200" />
                    </x-ui.field>
                    <x-ui.field :label="__('document::screens.edit.subtitle_ur')" for="header_subtitle_ur">
                        <x-ui.input id="header_subtitle_ur" name="header[subtitle_ur]" :value="old('header.subtitle_ur', $header['subtitle_ur'] ?? '')" maxlength="200" dir="rtl" lang="ur" />
                    </x-ui.field>
                </div>
            </x-ui.card>

            <x-ui.card class="space-y-4">
                <h2 class="text-base font-semibold text-ink">{{ __('document::screens.edit.footer_section') }}</h2>

                <div class="flex flex-wrap gap-4">
                    <label for="footer_show_printed_by" class="inline-flex min-h-11 items-center gap-2 text-sm text-ink">
                        <input id="footer_show_printed_by" type="checkbox" name="footer[show_printed_by]" value="1" @checked(old('footer.show_printed_by', (bool) ($footer['show_printed_by'] ?? true))) class="size-4 rounded border-border-strong">
                        <span>{{ __('document::screens.edit.show_printed_by') }}</span>
                    </label>
                    <label for="footer_show_printed_at" class="inline-flex min-h-11 items-center gap-2 text-sm text-ink">
                        <input id="footer_show_printed_at" type="checkbox" name="footer[show_printed_at]" value="1" @checked(old('footer.show_printed_at', (bool) ($footer['show_printed_at'] ?? true))) class="size-4 rounded border-border-strong">
                        <span>{{ __('document::screens.edit.show_printed_at') }}</span>
                    </label>
                    <label for="footer_show_qr" class="inline-flex min-h-11 items-center gap-2 text-sm text-ink">
                        <input id="footer_show_qr" type="checkbox" name="footer[show_qr]" value="1" @checked(old('footer.show_qr', (bool) ($footer['show_qr'] ?? true))) class="size-4 rounded border-border-strong">
                        <span>{{ __('document::screens.edit.show_qr') }}</span>
                    </label>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field :label="__('document::screens.edit.footer_note_en')" for="footer_note_en">
                        <x-ui.input id="footer_note_en" name="footer[note_en]" :value="old('footer.note_en', $footer['note_en'] ?? '')" maxlength="255" />
                    </x-ui.field>
                    <x-ui.field :label="__('document::screens.edit.footer_note_ur')" for="footer_note_ur">
                        <x-ui.input id="footer_note_ur" name="footer[note_ur]" :value="old('footer.note_ur', $footer['note_ur'] ?? '')" maxlength="255" dir="rtl" lang="ur" />
                    </x-ui.field>
                </div>
            </x-ui.card>

            @if ($documentType && $documentType->availableFields() !== [])
                <x-ui.card class="space-y-3">
                    <h2 class="text-base font-semibold text-ink">{{ __('document::screens.edit.fields_section') }}</h2>
                    <div class="flex flex-wrap gap-4">
                        @foreach ($documentType->availableFields() as $fieldKey => $fieldLabelKey)
                            <label for="field_shown_{{ $fieldKey }}" class="inline-flex min-h-11 items-center gap-2 text-sm text-ink">
                                <input id="field_shown_{{ $fieldKey }}" type="checkbox" name="fields_shown[{{ $fieldKey }}]" value="1" @checked((bool) ($fieldsShown[$fieldKey] ?? true)) class="size-4 rounded border-border-strong">
                                <span>{{ __($fieldLabelKey) }}</span>
                            </label>
                        @endforeach
                    </div>
                </x-ui.card>
            @endif

            <x-ui.card class="space-y-4">
                <div>
                    <h2 class="text-base font-semibold text-ink">{{ __('document::screens.edit.signatures_section') }}</h2>
                    <p class="mt-1 text-xs text-ink-muted">{{ __('document::screens.edit.signatures_hint') }}</p>
                </div>

                @for ($i = 0; $i < $slotCount; $i++)
                    @php
                        $sig = $existingSignatures[$i] ?? ['label_en' => '', 'label_ur' => '', 'stored_file_uuid' => null];
                    @endphp
                    <div class="rounded-md border border-border bg-surface-muted p-3">
                        <div class="grid gap-3 sm:grid-cols-2">
                            <x-ui.field :label="__('document::screens.edit.signature_label_en').' #'.($i + 1)" for="sig_label_en_{{ $i }}">
                                <x-ui.input id="sig_label_en_{{ $i }}" name="signatures[{{ $i }}][label_en]" :value="old('signatures.'.$i.'.label_en', $sig['label_en'] ?? '')" maxlength="80" />
                            </x-ui.field>
                            <x-ui.field :label="__('document::screens.edit.signature_label_ur').' #'.($i + 1)" for="sig_label_ur_{{ $i }}">
                                <x-ui.input id="sig_label_ur_{{ $i }}" name="signatures[{{ $i }}][label_ur]" :value="old('signatures.'.$i.'.label_ur', $sig['label_ur'] ?? '')" maxlength="80" dir="rtl" lang="ur" />
                            </x-ui.field>
                        </div>

                        <div class="mt-3 flex flex-wrap items-center gap-3">
                            <x-ui.field :label="__('document::screens.edit.signature_png')" for="sig_file_{{ $i }}" class="flex-1">
                                <input id="sig_file_{{ $i }}" type="file" name="signature_files[{{ $i }}]" accept="image/png" class="block w-full text-sm text-ink">
                            </x-ui.field>

                            @if (! empty($sig['stored_file_uuid']))
                                <input type="hidden" name="signatures[{{ $i }}][stored_file_uuid]" value="{{ $sig['stored_file_uuid'] }}">
                                <a href="{{ route('app.document.templates.signature', ['template' => $template, 'file_uuid' => $sig['stored_file_uuid']]) }}" target="_blank" rel="noopener" class="text-xs font-medium text-primary-text underline">
                                    {{ __('document::screens.edit.view_signature') }}
                                </a>
                            @endif
                        </div>
                    </div>
                @endfor
            </x-ui.card>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <x-ui.button type="submit" variant="primary" icon="check">
                    {{ __('document::screens.edit.save_template') }}
                </x-ui.button>
            </div>
        </form>

        <div class="space-y-4">
            <x-ui.card class="space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-base font-semibold text-ink">{{ __('document::screens.edit.preview_title') }}</h2>
                        <p class="text-xs text-ink-muted">{{ __('document::screens.edit.preview_hint') }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        @foreach ($availableModes as $mode)
                            <x-ui.button
                                :href="route('app.document.templates.edit', ['template' => $template, 'preview_locale' => $mode->value])"
                                :variant="$previewLocale === $mode->value ? 'secondary' : 'ghost'"
                                size="sm"
                            >
                                {{ $mode->label() }}
                            </x-ui.button>
                        @endforeach
                    </div>
                </div>

                <div class="overflow-hidden rounded-md border border-border bg-surface-muted">
                    @if ($documentType !== null)
                        <iframe
                            src="{{ $previewUrl }}"
                            title="{{ __('document::screens.edit.preview_title') }}"
                            class="h-[640px] w-full border-0"
                        ></iframe>
                    @else
                        <div class="p-6">
                            <x-ui.alert tone="info">{{ __('document::screens.edit.preview_unavailable') }}</x-ui.alert>
                        </div>
                    @endif
                </div>
            </x-ui.card>

            @can('delete', $template)
                <x-ui.card>
                    <x-ui.confirm-dialog
                        :level="1"
                        :title="__('document::screens.edit.delete_title')"
                        :description="__('document::screens.edit.delete_description')"
                        :confirm-label="__('document::screens.edit.delete_confirm')"
                        :action="route('app.document.templates.destroy', $template)"
                        method="DELETE"
                    >
                        <x-slot:trigger>
                            <x-ui.button type="button" variant="danger" size="sm">
                                {{ __('document::screens.edit.delete_button') }}
                            </x-ui.button>
                        </x-slot:trigger>
                    </x-ui.confirm-dialog>
                </x-ui.card>
            @endcan
        </div>
    </div>
@endcomponent
