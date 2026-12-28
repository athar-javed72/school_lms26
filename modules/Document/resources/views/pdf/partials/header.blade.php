@php
    /** @var \Modules\Document\Data\TemplateBrandingData $branding */
    /** @var \Modules\Document\Enums\DocumentLocaleMode $localeMode */
@endphp
<div class="pdf-header-band">
    <div class="doc-header-left">
        @if ($branding->logoDataUri)
            <img src="{{ $branding->logoDataUri }}" alt="{{ $branding->institutionNameEn }}" class="doc-logo">
        @endif
        <div>
            @if ($localeMode->includesEnglish())
                <div class="pdf-school-en">{{ $branding->institutionNameEn }}</div>
                @if ($branding->headerSubtitleEn)
                    <div class="doc-subtitle">{{ $branding->headerSubtitleEn }}</div>
                @endif
            @endif
            @if ($branding->branchAddress || $branding->branchPhone)
                <div class="pdf-meta-line">
                    @if ($branding->branchAddress)
                        <span>{{ $branding->branchAddress }}</span>
                    @endif
                    @if ($branding->branchAddress && $branding->branchPhone)
                        <span> | </span>
                    @endif
                    @if ($branding->branchPhone)
                        <span><bdi dir="ltr" class="numeric tabular-nums">{{ $branding->branchPhone }}</bdi></span>
                    @endif
                </div>
            @endif
        </div>
    </div>

    @if ($localeMode->includesUrdu() && $branding->institutionNameUr)
        <div class="pdf-school-ur" lang="ur" dir="rtl">
            <div>{{ $branding->institutionNameUr }}</div>
            @if ($branding->headerSubtitleUr)
                <div class="doc-subtitle">{{ $branding->headerSubtitleUr }}</div>
            @endif
        </div>
    @endif
</div>
