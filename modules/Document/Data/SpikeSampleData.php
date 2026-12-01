<?php

declare(strict_types=1);

namespace Modules\Document\Data;

final class SpikeSampleData
{
    /**
     * @return list<array{
     *     student_en: string,
     *     student_ur: string,
     *     father_en: string,
     *     father_ur: string,
     *     class_name: string
     * }>
     */
    public static function students(): array
    {
        return [
            [
                'student_en' => 'Ayesha Khan',
                'student_ur' => 'عائشہ خان',
                'father_en' => 'Imran Khan',
                'father_ur' => 'عمران خان',
                'class_name' => '9-A',
            ],
            [
                'student_en' => 'Muhammad Bilal',
                'student_ur' => 'محمد بلال',
                'father_en' => 'Tariq Mahmood',
                'father_ur' => 'طارق محمود',
                'class_name' => '10-B',
            ],
            [
                'student_en' => 'Fatima Zahra',
                'student_ur' => 'فاطمہ زہرا',
                'father_en' => 'Syed Ali Raza',
                'father_ur' => 'سید علی رضا',
                'class_name' => '8-A',
            ],
            [
                'student_en' => 'Hamza Ahmed',
                'student_ur' => 'حمزہ احمد',
                'father_en' => 'Naveed Ahmed',
                'father_ur' => 'نوید احمد',
                'class_name' => '7-C',
            ],
            [
                'student_en' => 'Zainab Bibi',
                'student_ur' => 'زینب بی بی',
                'father_en' => 'Muhammad Akram',
                'father_ur' => 'محمد اکرم',
                'class_name' => '6-A',
            ],
            [
                'student_en' => 'Usman Ghani',
                'student_ur' => 'عثمان غنی',
                'father_en' => 'Abdul Rauf',
                'father_ur' => 'عبدالرؤف',
                'class_name' => '9-B',
            ],
            [
                'student_en' => 'Maryam Nawaz',
                'student_ur' => 'مریم نواز',
                'father_en' => 'Shahid Iqbal',
                'father_ur' => 'شاہد اقبال',
                'class_name' => '5-A',
            ],
            [
                'student_en' => 'Hassan Raza',
                'student_ur' => 'حسن رضا',
                'father_en' => 'Ghulam Mustafa',
                'father_ur' => 'غلام مصطفیٰ',
                'class_name' => '10-A',
            ],
            [
                'student_en' => 'Khadija Tul Kubra',
                'student_ur' => 'خدیجۃ الکبریٰ',
                'father_en' => 'Faisal Javed',
                'father_ur' => 'فیصل جاوید',
                'class_name' => '8-B',
            ],
            [
                'student_en' => 'Saad Abdullah',
                'student_ur' => 'سعد عبداللہ',
                'father_en' => 'Khalid Hussain',
                'father_ur' => 'خالد حسین',
                'class_name' => '9-C',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function challanForIndex(int $index): array
    {
        $students = self::students();
        $entry = $students[$index % count($students)];
        $sequence = 412 + $index;
        $voucherNumber = sprintf('V-2026-11-%06d', $sequence);
        $consumerNumber = sprintf('1004 2026 %04d %04d', intdiv($sequence, 10000), $sequence % 10000);

        return [
            'institution_en' => 'Al-Falah Model High School',
            'institution_ur' => 'الفلاح ماڈل ہائی سکول',
            'branch_line' => 'Main Boulevard Campus, Gulberg III, Lahore | Tel: 042-35761204',
            'student_en' => $entry['student_en'],
            'student_ur' => $entry['student_ur'],
            'father_en' => $entry['father_en'],
            'father_ur' => $entry['father_ur'],
            'class_name' => $entry['class_name'],
            'voucher_number' => $voucherNumber,
            'due_date' => '10 Nov 2026',
            'billing_month' => 'November 2026',
            'tuition_fee' => 'Rs 8,500',
            'lab_fee' => 'Rs 500',
            'discount' => '-Rs 500',
            'net_payable' => 'Rs 8,500',
            'amount_words_en' => 'Eight Thousand Five Hundred Rupees Only',
            'amount_words_ur' => 'آٹھ ہزار پانچ سو روپے فقط',
            'consumer_number' => $consumerNumber,
            'barcode_text' => "*{$voucherNumber}*",
            'printed_at' => '01 Dec 2026, 09:00 AM',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function reportCardForDefault(): array
    {
        return [
            'institution_en' => 'Al-Falah Model High School',
            'institution_ur' => 'الفلاح ماڈل ہائی سکول',
            'branch_line' => 'Main Boulevard Campus, Gulberg III, Lahore | Tel: 042-35761204',
            'session' => '2025-26',
            'student_en' => 'Ayesha Khan',
            'student_ur' => 'عائشہ خان',
            'father_en' => 'Imran Khan',
            'father_ur' => 'عمران خان',
            'class_name' => '9-A',
            'roll_number' => '14',
            'admission_number' => 'ADM-2024-0198',
            'subjects' => [
                ['name_en' => 'English', 'name_ur' => 'انگریزی', 'max' => 100, 'obtained' => 84, 'grade' => 'A'],
                ['name_en' => 'Urdu', 'name_ur' => 'اردو', 'max' => 100, 'obtained' => 91, 'grade' => 'A+'],
                ['name_en' => 'Mathematics', 'name_ur' => 'ریاضی', 'max' => 100, 'obtained' => 95, 'grade' => 'A+'],
                ['name_en' => 'Physics', 'name_ur' => 'فزکس', 'max' => 100, 'obtained' => 88, 'grade' => 'A'],
                ['name_en' => 'Chemistry', 'name_ur' => 'کیمیا', 'max' => 100, 'obtained' => 82, 'grade' => 'A'],
                ['name_en' => 'Biology', 'name_ur' => 'حیاتیات', 'max' => 100, 'obtained' => 86, 'grade' => 'A'],
                ['name_en' => 'Islamiat', 'name_ur' => 'اسلامیات', 'max' => 100, 'obtained' => 85, 'grade' => 'A'],
                ['name_en' => 'Pakistan Studies', 'name_ur' => 'مطالعہ پاکستان', 'max' => 100, 'obtained' => 81, 'grade' => 'A'],
            ],
            'total_obtained' => 692,
            'total_max' => 800,
            'percentage' => '86.5%',
            'overall_grade' => 'A',
            'attendance' => '188 / 200 (94.0%)',
            'remarks_ur' => 'عائشہ نے اس سال بہت محنت کی۔ ریاضی اور سائنس میں اس کی کارکردگی نمایاں رہی۔ انگریزی تحریر میں مزید مشق کی ضرورت ہے۔',
            'remarks_en' => 'Ayesha worked very hard this year. Her performance in Mathematics and Science was outstanding. Further practice is needed in English composition.',
            'printed_at' => '01 Dec 2026, 09:00 AM',
        ];
    }
}
