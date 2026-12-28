<?php

declare(strict_types=1);

namespace Tests\Fixtures\Document;

use Modules\Document\Contracts\BatchDocumentDataProvider;
use Modules\Document\Data\DocumentData;
use Modules\Identity\Models\User;
use RuntimeException;

final class TestCertificateDataProvider implements BatchDocumentDataProvider
{
    /**
     * @param  list<mixed>  $subjects
     * @param  array<string, mixed>  $options
     * @return array<int, DocumentData>
     */
    public function provideMany(array $subjects, array $options = []): array
    {
        $userIds = [];
        foreach ($subjects as $subject) {
            if (is_int($subject)) {
                $userIds[] = $subject;
            }
        }

        $users = $userIds !== []
            ? User::query()->whereIn('id', array_values(array_unique($userIds)))->get()->keyBy('id')
            : collect();

        $results = [];
        foreach ($subjects as $index => $subject) {
            if (is_int($subject)) {
                $user = $users->get($subject);
                if ($user === null) {
                    continue;
                }
                $results[$index] = $this->provide($user, $options);

                continue;
            }

            if (is_array($subject) && ($subject['should_fail'] ?? false) === true) {
                continue;
            }

            $results[$index] = $this->provide($subject, $options);
        }

        return $results;
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public function provide(mixed $subject, array $options = []): DocumentData
    {
        if (is_array($subject) && ($subject['should_fail'] ?? false) === true) {
            $name = is_string($subject['holder_name'] ?? null) ? $subject['holder_name'] : 'unknown';
            throw new RuntimeException("Simulated render failure for {$name}");
        }

        if (is_object($subject)) {
            $holderEn = isset($subject->name) && is_string($subject->name) ? $subject->name : 'Ayesha Khan';
            $holderUr = isset($subject->name_ur) && is_string($subject->name_ur) ? $subject->name_ur : 'عائشہ خان';
            $subjectType = method_exists($subject, 'getMorphClass') ? (string) $subject->getMorphClass() : null;
            $subjectId = method_exists($subject, 'getKey') && is_numeric($subject->getKey()) ? (int) $subject->getKey() : null;

            return new DocumentData(
                fields: [
                    'class_name' => '9-A',
                    'achievement_en' => 'Awarded for outstanding academic performance in the annual examination.',
                    'achievement_ur' => 'سالانہ امتحان میں نمایاں تعلیمی کارکردگی پر عطا کیا گیا۔',
                    'remarks_en' => 'Ayesha worked diligently throughout the academic year.',
                    'remarks_ur' => 'عائشہ نے تعلیمی سال کے دوران بہت محنت کی۔',
                    'issued_date' => '24 Dec 2026',
                ],
                titleEn: 'Certificate of Merit',
                titleUr: 'سند امتیاز',
                subjectType: $subjectType,
                subjectId: $subjectId,
                institutionId: isset($options['institution_id']) && is_numeric($options['institution_id']) ? (int) $options['institution_id'] : null,
                branchId: isset($options['branch_id']) && is_numeric($options['branch_id']) ? (int) $options['branch_id'] : null,
                holderName: $holderEn,
                holderNameUr: $holderUr,
            );
        }

        $arr = is_array($subject) ? $subject : [];

        return new DocumentData(
            fields: [
                'class_name' => is_string($arr['class_name'] ?? null) ? $arr['class_name'] : '9-A',
                'achievement_en' => is_string($arr['achievement_en'] ?? null) ? $arr['achievement_en'] : 'Awarded for outstanding academic performance in the annual examination.',
                'achievement_ur' => is_string($arr['achievement_ur'] ?? null) ? $arr['achievement_ur'] : 'سالانہ امتحان میں نمایاں تعلیمی کارکردگی پر عطا کیا گیا۔',
                'remarks_en' => is_string($arr['remarks_en'] ?? null) ? $arr['remarks_en'] : 'Consistent effort across Mathematics and Science.',
                'remarks_ur' => is_string($arr['remarks_ur'] ?? null) ? $arr['remarks_ur'] : 'ریاضی اور سائنس میں مسلسل محنت اور بہترین کارکردگی۔',
                'issued_date' => is_string($arr['issued_date'] ?? null) ? $arr['issued_date'] : '24 Dec 2026',
            ],
            titleEn: is_string($arr['title_en'] ?? null) ? $arr['title_en'] : 'Certificate of Merit',
            titleUr: is_string($arr['title_ur'] ?? null) ? $arr['title_ur'] : 'سند امتیاز',
            subjectType: is_string($arr['subject_type'] ?? null) ? $arr['subject_type'] : 'user',
            subjectId: is_numeric($arr['subject_id'] ?? null) ? (int) $arr['subject_id'] : 1,
            institutionId: is_numeric($arr['institution_id'] ?? null) ? (int) $arr['institution_id'] : null,
            branchId: is_numeric($arr['branch_id'] ?? null) ? (int) $arr['branch_id'] : null,
            holderName: is_string($arr['holder_name'] ?? null) ? $arr['holder_name'] : 'Ayesha Khan',
            holderNameUr: is_string($arr['holder_name_ur'] ?? null) ? $arr['holder_name_ur'] : 'عائشہ خان',
        );
    }

    public function sample(): DocumentData
    {
        return new DocumentData(
            fields: [
                'class_name' => '9-A',
                'achievement_en' => 'Awarded for securing First Position in the Annual Examination 2026.',
                'achievement_ur' => 'سالانہ امتحان 2026 میں پہلی پوزیشن حاصل کرنے پر عطا کیا گیا۔',
                'remarks_en' => 'Ayesha worked very hard this year. Her performance in Mathematics and Science was outstanding.',
                'remarks_ur' => 'عائشہ نے اس سال بہت محنت کی۔ ریاضی اور سائنس میں اس کی کارکردگی نمایاں رہی۔',
                'issued_date' => '24 Dec 2026',
            ],
            titleEn: 'Certificate of Merit',
            titleUr: 'سند امتیاز',
            subjectType: 'user',
            subjectId: 0,
            holderName: 'Ayesha Khan',
            holderNameUr: 'عائشہ خان',
        );
    }
}
