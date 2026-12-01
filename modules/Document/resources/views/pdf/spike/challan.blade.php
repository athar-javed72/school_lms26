@php
    $data = array_merge(\Modules\Document\Data\SpikeSampleData::challanForIndex(0), $challan ?? []);
    $copies = [
        ['en' => 'Bank Copy', 'ur' => 'بینک کاپی', 'sign' => 'Bank Stamp / Sign'],
        ['en' => 'School Copy', 'ur' => 'سکول کاپی', 'sign' => 'School Stamp / Sign'],
        ['en' => 'Parent Copy', 'ur' => 'والدین کاپی', 'sign' => 'Parent Signature'],
    ];
@endphp
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="utf-8">
    <title>Fee Challan - {{ $data['voucher_number'] }}</title>
    @pdfStyles
</head>
<body>
<div class="pdf-page">
    <div class="challan-grid">
        @foreach ($copies as $copy)
            <div class="challan-copy">
                <div class="pdf-header-band pdf-header-band--compact">
                    <div>
                        <div class="challan-school-en">{{ $data['institution_en'] }}</div>
                        <div class="pdf-meta-line">Main Boulevard Campus, Gulberg III, Lahore | Tel: <bdi dir="ltr" class="numeric tabular-nums">042-35761204</bdi></div>
                    </div>
                    <div class="challan-school-ur" lang="ur" dir="rtl">{{ $data['institution_ur'] }}</div>
                </div>

                <div class="challan-copy-badge">
                    <span>{{ $copy['en'] }}</span>
                    <span lang="ur" dir="rtl">{{ $copy['ur'] }}</span>
                </div>

                <table class="challan-kv">
                    <tbody>
                        <tr>
                            <th>Voucher #</th>
                            <td><bdi dir="ltr" class="numeric tabular-nums pdf-bold">{{ $data['voucher_number'] }}</bdi></td>
                            <th>Due Date</th>
                            <td><bdi dir="ltr" class="numeric tabular-nums pdf-bold">{{ $data['due_date'] }}</bdi></td>
                        </tr>
                        <tr>
                            <th>Month</th>
                            <td>{{ $data['billing_month'] }}</td>
                            <th>Class</th>
                            <td><bdi dir="ltr" class="numeric tabular-nums">{{ $data['class_name'] }}</bdi></td>
                        </tr>
                        <tr>
                            <th>Student</th>
                            <td colspan="3">
                                <span>{{ $data['student_en'] }}</span>
                                <span class="pdf-muted"> / </span>
                                <span lang="ur" dir="rtl">{{ $data['student_ur'] }}</span>
                            </td>
                        </tr>
                        <tr>
                            <th>Father</th>
                            <td colspan="3">
                                <span>{{ $data['father_en'] }}</span>
                                <span class="pdf-muted"> / </span>
                                <span lang="ur" dir="rtl">{{ $data['father_ur'] }}</span>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <table class="challan-items">
                    <thead>
                        <tr>
                            <th>Fee Head / <span lang="ur" dir="rtl">مد</span></th>
                            <th class="pdf-text-end">Amount / <span lang="ur" dir="rtl">رقم</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>Tuition Fee (<span lang="ur" dir="rtl">ماہانہ فیس</span>)</td>
                            <td class="pdf-text-end"><bdi dir="ltr" class="numeric tabular-nums">{{ $data['tuition_fee'] }}</bdi></td>
                        </tr>
                        <tr>
                            <td>Lab Fee (<span lang="ur" dir="rtl">لیب فیس</span>)</td>
                            <td class="pdf-text-end"><bdi dir="ltr" class="numeric tabular-nums">{{ $data['lab_fee'] }}</bdi></td>
                        </tr>
                        <tr>
                            <td>Discount (<span lang="ur" dir="rtl">رعایت</span>)</td>
                            <td class="pdf-text-end"><bdi dir="ltr" class="numeric tabular-nums">{{ $data['discount'] }}</bdi></td>
                        </tr>
                        <tr class="challan-total-row">
                            <td>Net Payable (<span lang="ur" dir="rtl">قابلِ ادائیگی</span>)</td>
                            <td class="pdf-text-end"><bdi dir="ltr" class="numeric tabular-nums">{{ $data['net_payable'] }}</bdi></td>
                        </tr>
                    </tbody>
                </table>

                <div class="challan-words-box">
                    <div><strong>In words:</strong> {{ $data['amount_words_en'] }}</div>
                    <div lang="ur" dir="rtl"><strong>الفاظ میں:</strong> {{ $data['amount_words_ur'] }}</div>
                </div>

                <div class="challan-consumer-box">
                    <div class="pdf-muted">
                        1Link Consumer # <bdi dir="ltr" class="numeric tabular-nums pdf-bold">{{ $data['consumer_number'] }}</bdi>
                    </div>
                    <div class="challan-barcode-text"><bdi dir="ltr" class="numeric tabular-nums">{{ $data['barcode_text'] }}</bdi></div>
                </div>

                <div class="challan-sign-row">
                    <span>{{ $copy['sign'] }}</span>
                    <span>Printed: <bdi dir="ltr" class="numeric tabular-nums">{{ $data['printed_at'] }}</bdi></span>
                </div>
            </div>
        @endforeach
    </div>
</div>
</body>
</html>
