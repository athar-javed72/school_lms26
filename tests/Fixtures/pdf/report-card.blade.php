@php
    $data = array_merge(\Modules\Document\Data\SpikeSampleData::reportCardForDefault(), $report ?? []);
@endphp
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="utf-8">
    <title>Report Card - {{ $data['student_en'] }}</title>
    @pdfStyles
</head>
<body>
<div class="pdf-page">
    <div class="pdf-header-band">
        <div>
            <div class="pdf-school-en">{{ $data['institution_en'] }}</div>
            <div class="pdf-meta-line">{{ $data['branch_line'] }}</div>
        </div>
        <div class="pdf-school-ur" lang="ur" dir="rtl">{{ $data['institution_ur'] }}</div>
    </div>

    <div class="report-title-bar">
        <span>Annual Examination Report Card (Session <bdi dir="ltr" class="numeric tabular-nums">{{ $data['session'] }}</bdi>)</span>
        <span lang="ur" dir="rtl">سالانہ امتحانی نتیجہ کارڈ</span>
    </div>

    <table class="report-identity">
        <tbody>
            <tr>
                <th>Student Name / <span lang="ur" dir="rtl">طالب علم</span></th>
                <td>
                    <strong>{{ $data['student_en'] }}</strong>
                    <span class="pdf-muted"> / </span>
                    <span lang="ur" dir="rtl">{{ $data['student_ur'] }}</span>
                </td>
                <th>Class / <span lang="ur" dir="rtl">جماعت</span></th>
                <td><bdi dir="ltr" class="numeric tabular-nums pdf-bold">{{ $data['class_name'] }}</bdi></td>
            </tr>
            <tr>
                <th>Father Name / <span lang="ur" dir="rtl">ولدیت</span></th>
                <td>
                    {{ $data['father_en'] }}
                    <span class="pdf-muted"> / </span>
                    <span lang="ur" dir="rtl">{{ $data['father_ur'] }}</span>
                </td>
                <th>Roll # / Admission #</th>
                <td>
                    <bdi dir="ltr" class="numeric tabular-nums">{{ $data['roll_number'] }}</bdi>
                    <span class="pdf-muted"> / </span>
                    <bdi dir="ltr" class="numeric tabular-nums">{{ $data['admission_number'] }}</bdi>
                </td>
            </tr>
        </tbody>
    </table>

    <table class="report-marks">
        <thead>
            <tr>
                <th class="pdf-text-center">#</th>
                <th>Subject</th>
                <th lang="ur" dir="rtl">مضمون</th>
                <th class="pdf-text-end">Max Marks</th>
                <th class="pdf-text-end">Obtained</th>
                <th class="pdf-text-center">Grade</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($data['subjects'] as $index => $subject)
                <tr>
                    <td class="pdf-text-center"><bdi dir="ltr" class="numeric tabular-nums">{{ $index + 1 }}</bdi></td>
                    <td>{{ $subject['name_en'] }}</td>
                    <td lang="ur" dir="rtl">{{ $subject['name_ur'] }}</td>
                    <td class="pdf-text-end"><bdi dir="ltr" class="numeric tabular-nums">{{ $subject['max'] }}</bdi></td>
                    <td class="pdf-text-end"><bdi dir="ltr" class="numeric tabular-nums">{{ $subject['obtained'] }}</bdi></td>
                    <td class="pdf-text-center pdf-bold">{{ $subject['grade'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="report-summary-grid">
        <div class="report-summary-cell">
            <span class="pdf-muted">Total Marks:</span>
            <strong class="pdf-bold"><bdi dir="ltr" class="numeric tabular-nums">{{ $data['total_obtained'] }} / {{ $data['total_max'] }}</bdi></strong>
        </div>
        <div class="report-summary-cell">
            <span class="pdf-muted">Percentage:</span>
            <strong class="pdf-bold"><bdi dir="ltr" class="numeric tabular-nums">{{ $data['percentage'] }}</bdi></strong>
        </div>
        <div class="report-summary-cell">
            <span class="pdf-muted">Grade:</span>
            <strong class="pdf-bold">{{ $data['overall_grade'] }}</strong>
        </div>
        <div class="report-summary-cell">
            <span class="pdf-muted">Attendance:</span>
            <strong class="pdf-bold"><bdi dir="ltr" class="numeric tabular-nums">{{ $data['attendance'] }}</bdi></strong>
        </div>
    </div>

    <div class="report-remarks-box">
        <div class="report-remarks-heading">
            <span>Teacher Remarks</span>
            <span lang="ur" dir="rtl">استاد کے ریمارکس</span>
        </div>
        <div class="report-remarks-ur-wrap" lang="ur" dir="rtl">
            <p class="report-remarks-ur">{{ $data['remarks_ur'] }}</p>
        </div>
        <p class="pdf-muted" style="margin: 4px 0 0 0; font-size: 8.5pt;">{{ $data['remarks_en'] }}</p>
    </div>

    <div class="report-signatures">
        <div class="report-signature-cell">
            <div class="report-signature-line">Class Teacher / <span lang="ur" dir="rtl">انچارج استاد</span></div>
        </div>
        <div class="report-signature-cell">
            <div class="report-signature-line">Principal / <span lang="ur" dir="rtl">پرنسپل</span></div>
        </div>
        <div class="report-signature-cell">
            <div class="report-signature-line">Parent / Guardian / <span lang="ur" dir="rtl">سرپرست</span></div>
        </div>
    </div>

    <div class="pdf-footer">
        <span>Printed by: Academic Office | Printed at: <bdi dir="ltr" class="numeric tabular-nums">{{ $data['printed_at'] }}</bdi></span>
        <span>Page <bdi dir="ltr" class="numeric tabular-nums">1</bdi> of <bdi dir="ltr" class="numeric tabular-nums">1</bdi></span>
    </div>
</div>
</body>
</html>
