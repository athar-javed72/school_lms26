@php
    /** @var \Modules\Document\Data\TemplateBrandingData $branding */
    /** @var \Modules\Document\Enums\DocumentLocaleMode $localeMode */
    $hasFooterNote = ($localeMode->includesEnglish() && $branding->footerNoteEn)
        || ($localeMode->includesUrdu() && $branding->footerNoteUr);
@endphp
@if ($hasFooterNote || ! empty($verificationCode))
    <div class="doc-footer-strip">
        <div>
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
@endif
