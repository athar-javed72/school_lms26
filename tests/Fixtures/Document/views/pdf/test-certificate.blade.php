<!DOCTYPE html>
<html lang="{{ $localeMode->htmlLang() }}" dir="{{ $localeMode->htmlDir() }}">
<head>
    <meta charset="utf-8">
    <title>{{ $localeMode === \Modules\Document\Enums\DocumentLocaleMode::Ur && $data->titleUr ? $data->titleUr : $data->titleEn }} - {{ $localeMode === \Modules\Document\Enums\DocumentLocaleMode::Ur && $data->holderNameUr ? $data->holderNameUr : $data->holderName }}</title>
    @pdfStyles
</head>
<body>
<div class="pdf-page">
    @include('document::pdf.partials.header')

    <div class="doc-certificate-frame">
        @if (! empty($serialNo))
            <div class="doc-serial-bar">
                <span>
                    @if ($localeMode === \Modules\Document\Enums\DocumentLocaleMode::Ur)
                        <span lang="ur" dir="rtl">سیریل نمبر:</span>
                    @else
                        <span>Serial No:</span>
                    @endif
                    <bdi dir="ltr" class="numeric tabular-nums pdf-bold">{{ $serialNo }}</bdi>
                </span>
                <span>
                    @if ($localeMode === \Modules\Document\Enums\DocumentLocaleMode::Ur)
                        <span lang="ur" dir="rtl">تاریخ:</span>
                        @if (! empty($data->fields['issued_date']))
                            <bdi dir="rtl" class="date-ur">{{ \Modules\Core\Services\Formatting::date($data->fields['issued_date'], 'date', null, 'ur') }}</bdi>
                        @endif
                    @else
                        <span>Date:</span>
                        <bdi dir="ltr" class="numeric tabular-nums">{{ $data->fields['issued_date'] ?? '' }}</bdi>
                    @endif
                </span>
            </div>
        @endif

        @if ($localeMode->includesEnglish())
            <h1 class="doc-title-en">{{ $data->titleEn }}</h1>
        @endif
        @if ($localeMode->includesUrdu() && $data->titleUr)
            <h1 class="doc-title-ur" lang="ur" dir="rtl">{{ $data->titleUr }}</h1>
        @endif

        @if ($localeMode->includesEnglish())
            <p class="doc-body-en">
                This is to certify that
                <span class="doc-holder-name">{{ $data->holderName }}</span>
                @if (($fieldsShown['class_name'] ?? true) && ! empty($data->fields['class_name']))
                    of Class <bdi dir="ltr" class="numeric tabular-nums pdf-bold">{{ $data->fields['class_name'] }}</bdi>
                @endif
                @if (($fieldsShown['achievement'] ?? true) && ! empty($data->fields['achievement_en']))
                    — {{ $data->fields['achievement_en'] }}
                @endif
            </p>
        @endif

        @if ($localeMode->includesUrdu())
            <p class="doc-body-ur" lang="ur" dir="rtl">
                تصدیق کی جاتی ہے کہ
                <span class="doc-holder-name">{{ $data->holderNameUr ?? $data->holderName }}</span>
                @if (($fieldsShown['class_name'] ?? true) && ! empty($data->fields['class_name']))
                    جماعت <bdi dir="ltr" class="numeric tabular-nums pdf-bold">{{ $data->fields['class_name'] }}</bdi>
                @endif
                @if (($fieldsShown['achievement'] ?? true) && ! empty($data->fields['achievement_ur']))
                    — {{ $data->fields['achievement_ur'] }}
                @endif
            </p>
        @endif

        @if (($fieldsShown['remarks'] ?? true) && (! empty($data->fields['remarks_en']) || ! empty($data->fields['remarks_ur'])))
            <table class="doc-fields-table">
                <tbody>
                    @if ($localeMode->includesEnglish() && ! empty($data->fields['remarks_en']))
                        <tr>
                            <th>Remarks</th>
                            <td>{{ $data->fields['remarks_en'] }}</td>
                        </tr>
                    @endif
                    @if ($localeMode->includesUrdu() && ! empty($data->fields['remarks_ur']))
                        <tr>
                            <th lang="ur" dir="rtl">ریمارکس</th>
                            <td lang="ur" dir="rtl">{{ $data->fields['remarks_ur'] }}</td>
                        </tr>
                    @endif
                </tbody>
            </table>
        @endif

        @include('document::pdf.partials.signatures')
    </div>

    @include('document::pdf.partials.footer')
</div>
</body>
</html>
