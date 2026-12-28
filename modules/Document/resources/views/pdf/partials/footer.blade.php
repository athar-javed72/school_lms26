@php
    /** @var \Modules\Document\Data\TemplateBrandingData $branding */
    /** @var \Modules\Document\Enums\DocumentLocaleMode $localeMode */
    /** @var array<string, mixed> $templateOptions */
    $footerOptions = is_array($templateOptions['footer'] ?? null) ? $templateOptions['footer'] : [];
    $showPrintedBy = (bool) ($footerOptions['show_printed_by'] ?? true);
    $showPrintedAt = (bool) ($footerOptions['show_printed_at'] ?? true);
@endphp
<div class="doc-footer-strip">
    <div>
        @if ($showPrintedBy || $showPrintedAt)
            <div>
                @if ($showPrintedBy)
                    @if ($localeMode === \Modules\Document\Enums\DocumentLocaleMode::Ur)
                        <span lang="ur" dir="rtl">پرنٹ کنندہ: <bdi>{{ $printedBy }}</bdi></span>
                    @else
                        <span>Printed by: <bdi>{{ $printedBy }}</bdi></span>
                    @endif
                @endif
                @if ($showPrintedBy && $showPrintedAt)
                    <span> | </span>
                @endif
                @if ($showPrintedAt)
                    @if ($localeMode === \Modules\Document\Enums\DocumentLocaleMode::Ur)
                        <span lang="ur" dir="rtl">وقتِ اشاعت: <bdi dir="ltr" class="numeric tabular-nums">{{ $printedAt }}</bdi></span>
                    @else
                        <span>Printed at: <bdi dir="ltr" class="numeric tabular-nums">{{ $printedAt }}</bdi></span>
                    @endif
                @endif
            </div>
        @endif
        @if ($localeMode->includesEnglish() && $branding->footerNoteEn)
            <div class="doc-footer-note">{{ $branding->footerNoteEn }}</div>
        @endif
        @if ($localeMode->includesUrdu() && $branding->footerNoteUr)
            <div class="doc-footer-note" lang="ur" dir="rtl">{{ $branding->footerNoteUr }}</div>
        @endif
    </div>

    @if (! empty($verificationCode))
        <div class="doc-qr-box">
            <div>
                <div class="doc-verify-label">
                    @if ($localeMode === \Modules\Document\Enums\DocumentLocaleMode::Ur)
                        <span lang="ur" dir="rtl">تصدیقی کوڈ</span>
                    @else
                        <span>Verification code</span>
                    @endif
                </div>
                <div class="doc-verify-code"><bdi dir="ltr" class="numeric tabular-nums">{{ $verificationCode }}</bdi></div>
            </div>
            @if (! empty($qrDataUri))
                <img src="{{ $qrDataUri }}" alt="{{ $verificationCode }}" class="doc-qr-img">
            @endif
        </div>
    @endif
</div>
