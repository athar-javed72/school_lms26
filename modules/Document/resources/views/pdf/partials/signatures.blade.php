@php
    /** @var \Modules\Document\Data\TemplateBrandingData $branding */
    /** @var \Modules\Document\Enums\DocumentLocaleMode $localeMode */
    $signatures = $branding->signatures;
@endphp
@if ($signatures !== [])
    <div class="doc-signatures">
        @foreach ($signatures as $sig)
            <div class="doc-signature-cell">
                @if (! empty($sig['image_data_uri']))
                    <img src="{{ $sig['image_data_uri'] }}" alt="{{ $sig['label_en'] }}" class="doc-signature-img">
                @else
                    <div class="doc-spacer-top"></div>
                @endif
                <div class="doc-signature-line">
                    @if ($localeMode->includesEnglish())
                        <span>{{ $sig['label_en'] }}</span>
                    @endif
                    @if ($localeMode === \Modules\Document\Enums\DocumentLocaleMode::Bilingual && ! empty($sig['label_ur']))
                        <span class="pdf-muted"> / </span>
                    @endif
                    @if ($localeMode->includesUrdu() && ! empty($sig['label_ur']))
                        <span lang="ur" dir="rtl">{{ $sig['label_ur'] }}</span>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
@endif
