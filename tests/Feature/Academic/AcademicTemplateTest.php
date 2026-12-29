<?php

declare(strict_types=1);

use Modules\Academic\Actions\ApplyAcademicTemplate;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\EducationLevelProgression;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Models\StudyGroupElectiveBucket;
use Modules\Academic\Models\StudyGroupSubject;
use Modules\Academic\Models\Subject;
use Modules\Organization\Enums\InstitutionCurriculum;
use Modules\Organization\Enums\InstitutionType;
use Modules\Organization\Models\Institution;
use Modules\Organization\Models\Organization;
use Modules\Settings\Models\TranslationOverride;

it('applies exact level counts, groups, progressions, buckets, and idempotency for every curriculum and institution type', function (
    InstitutionCurriculum $curriculum,
    InstitutionType $type,
    int $expectedLevels,
    array $expectedGroupCodes,
    bool $expectO3Inactive,
): void {
    $org = Organization::factory()->create();

    inTenant($org, static function () use ($curriculum, $type, $expectedLevels, $expectedGroupCodes, $expectO3Inactive): void {
        $institution = Institution::factory()->create([
            'type' => $type,
            'curriculum' => $curriculum,
        ]);

        $applier = app(ApplyAcademicTemplate::class);
        $first = $applier->execute($institution, $curriculum);

        expect($first->levelsCreated)->toBe($expectedLevels);
        expect(EducationLevel::query()->where('institution_id', $institution->id)->count())->toBe($expectedLevels);

        // PG to C8 always carry track common (DEC-77)
        $commonCodes = ['PG', 'NUR', 'PREP', 'C1', 'C2', 'C3', 'C4', 'C5', 'C6', 'C7', 'C8'];
        EducationLevel::query()
            ->where('institution_id', $institution->id)
            ->whereIn('code', $commonCodes)
            ->get()
            ->each(static fn (EducationLevel $lvl) => expect($lvl->track)->toBe(AcademicTrack::Common));

        if ($expectO3Inactive) {
            $o3 = EducationLevel::query()->where('institution_id', $institution->id)->where('code', 'O3')->firstOrFail();
            expect($o3->is_active)->toBeFalse();
        }

        // Study groups match Decision E (GEN always seeded)
        $actualGroups = StudyGroup::query()
            ->where('institution_id', $institution->id)
            ->orderBy('code')
            ->pluck('code')
            ->all();
        sort($expectedGroupCodes);
        expect($actualGroups)->toBe($expectedGroupCodes);

        $gen = StudyGroup::query()->where('institution_id', $institution->id)->where('code', 'GEN')->firstOrFail();
        expect($gen->is_system)->toBeTrue()->and($gen->is_active)->toBeTrue();

        // Check national matric inactive groups when present
        foreach (['MHS', 'MAG', 'MFD'] as $inactiveCode) {
            $grp = StudyGroup::query()->where('institution_id', $institution->id)->where('code', $inactiveCode)->first();
            if ($grp !== null) {
                expect($grp->is_active)->toBeFalse();
            }
        }

        // Check ACC naming & single subject row per institution (Decision C)
        $acc = Subject::query()->where('institution_id', $institution->id)->where('code', 'ACC')->firstOrFail();
        expect($acc->name)->toBe($curriculum === InstitutionCurriculum::Cambridge ? 'Accounting' : 'Principles of Accounting');

        // Edit one subject and verify second run is idempotent and preserves edits (DEC-65)
        $eng = Subject::query()->where('institution_id', $institution->id)->where('code', 'ENG')->firstOrFail();
        $eng->update(['name' => 'Custom English']);

        $second = $applier->execute($institution, $curriculum);
        expect($second->levelsCreated)->toBe(0)
            ->and($second->progressionsCreated)->toBe(0)
            ->and($second->groupsCreated)->toBe(0)
            ->and($second->groupLevelsCreated)->toBe(0)
            ->and($second->bucketsCreated)->toBe(0)
            ->and($second->subjectsCreated)->toBe(0)
            ->and($second->mappingsCreated)->toBe(0);

        expect($eng->fresh()->name)->toBe('Custom English');
        assertAudited('academic.template.applied', $institution);
    });
})->with([
    'national school' => [
        InstitutionCurriculum::National,
        InstitutionType::School,
        13,
        ['GEN', 'MSCI', 'MCS', 'MART', 'MHS', 'MAG', 'MFD'],
        false,
    ],
    'national college' => [
        InstitutionCurriculum::National,
        InstitutionType::College,
        2,
        ['GEN', 'FSPM', 'FSPE', 'ICS', 'ICOM', 'FA'],
        false,
    ],
    'national school_and_college' => [
        InstitutionCurriculum::National,
        InstitutionType::SchoolAndCollege,
        15,
        ['GEN', 'MSCI', 'MCS', 'MART', 'MHS', 'MAG', 'MFD', 'FSPM', 'FSPE', 'ICS', 'ICOM', 'FA'],
        false,
    ],
    'cambridge school' => [
        InstitutionCurriculum::Cambridge,
        InstitutionType::School,
        16,
        ['GEN', 'OLVL', 'AL_PM', 'AL_PE', 'AL_CS', 'AL_BUS', 'AL_GEN'],
        true,
    ],
    'cambridge college' => [
        InstitutionCurriculum::Cambridge,
        InstitutionType::College,
        2,
        ['GEN', 'AL_PM', 'AL_PE', 'AL_CS', 'AL_BUS', 'AL_GEN'],
        false,
    ],
    'cambridge school_and_college' => [
        InstitutionCurriculum::Cambridge,
        InstitutionType::SchoolAndCollege,
        16,
        ['GEN', 'OLVL', 'AL_PM', 'AL_PE', 'AL_CS', 'AL_BUS', 'AL_GEN'],
        true,
    ],
    'dual school' => [
        InstitutionCurriculum::Dual,
        InstitutionType::School,
        18,
        ['GEN', 'MSCI', 'MCS', 'MART', 'MHS', 'MAG', 'MFD', 'OLVL', 'AL_PM', 'AL_PE', 'AL_CS', 'AL_BUS', 'AL_GEN'],
        true,
    ],
    'dual college' => [
        InstitutionCurriculum::Dual,
        InstitutionType::College,
        4,
        ['GEN', 'FSPM', 'FSPE', 'ICS', 'ICOM', 'FA', 'AL_PM', 'AL_PE', 'AL_CS', 'AL_BUS', 'AL_GEN'],
        false,
    ],
    'dual school_and_college' => [
        InstitutionCurriculum::Dual,
        InstitutionType::SchoolAndCollege,
        20,
        ['GEN', 'MSCI', 'MCS', 'MART', 'MHS', 'MAG', 'MFD', 'FSPM', 'FSPE', 'ICS', 'ICOM', 'FA', 'OLVL', 'AL_PM', 'AL_PE', 'AL_CS', 'AL_BUS', 'AL_GEN'],
        true,
    ],
]);

it('seeds alternative sets, buckets, Cambridge overrides, periods, and missing D06 codes exactly per owner decisions', function (): void {
    $org = Organization::factory()->create();

    inTenant($org, static function (): void {
        $institution = Institution::factory()->create([
            'type' => InstitutionType::SchoolAndCollege,
            'curriculum' => InstitutionCurriculum::Dual,
        ]);

        app(ApplyAcademicTemplate::class)->execute($institution);

        $levels = EducationLevel::query()->where('institution_id', $institution->id)->get()->keyBy('code');
        $groups = StudyGroup::query()->where('institution_id', $institution->id)->get()->keyBy('code');
        $subjects = Subject::query()->where('institution_id', $institution->id)->get()->keyBy('code');

        // Missing codes from Decision C exist once
        foreach (['HSC', 'AGR', 'FDN', 'BNK', 'CST'] as $code) {
            expect($subjects->has($code))->toBeTrue("Missing subject {$code}");
        }

        // Single row for PHY with D06 default on subjects and Cambridge split on OLVL mapping
        expect($subjects->get('PHY')->default_components)->toEqual([
            ['code' => 'TH', 'name' => 'Theory', 'max' => 75],
            ['code' => 'PR', 'name' => 'Practical', 'max' => 25],
        ]);

        $olvlPhy = StudyGroupSubject::query()
            ->where('study_group_id', $groups['OLVL']->id)
            ->where('education_level_id', $levels['O1']->id)
            ->where('subject_id', $subjects['PHY']->id)
            ->firstOrFail();
        expect(array_sum(array_column($olvlPhy->default_components ?? [], 'max')))->toBe(100);

        // Decision D periods: 3 for ISL, ETH, TQ, PST, ART; 5 for others
        $genPgIsl = StudyGroupSubject::query()
            ->where('study_group_id', $groups['GEN']->id)
            ->where('education_level_id', $levels['PG']->id)
            ->where('subject_id', $subjects['ISL']->id)
            ->firstOrFail();
        expect($genPgIsl->default_periods_per_week)->toBe(3)->and($genPgIsl->alternative_set)->toBeNull();

        $genC6Tq = StudyGroupSubject::query()
            ->where('study_group_id', $groups['GEN']->id)
            ->where('education_level_id', $levels['C6']->id)
            ->where('subject_id', $subjects['TQ']->id)
            ->firstOrFail();
        expect($genC6Tq->alternative_set)->toBe('religion_quran');

        // OLVL alternative sets and option blocks (choose exactly 1 with Block labels)
        $olvlBuckets = StudyGroupElectiveBucket::query()
            ->where('study_group_id', $groups['OLVL']->id)
            ->where('education_level_id', $levels['O1']->id)
            ->get()
            ->keyBy('bucket_code');
        expect($olvlBuckets['block_a']->min_choices)->toBe(1)
            ->and($olvlBuckets['block_a']->max_choices)->toBe(1)
            ->and($olvlBuckets['block_a']->timetable_block_label)->toBe('Block A')
            ->and($olvlBuckets['block_b']->timetable_block_label)->toBe('Block B')
            ->and($olvlBuckets['block_c']->timetable_block_label)->toBe('Block C');

        // A Level EGP optional on AS only with as_only qualification (Decision F)
        $egpBucketAs = StudyGroupElectiveBucket::query()
            ->where('study_group_id', $groups['AL_PM']->id)
            ->where('education_level_id', $levels['AS']->id)
            ->where('bucket_code', 'egp_optional')
            ->firstOrFail();
        expect($egpBucketAs->min_choices)->toBe(0)->and($egpBucketAs->max_choices)->toBe(1);

        $egpBucketA2 = StudyGroupElectiveBucket::query()
            ->where('study_group_id', $groups['AL_PM']->id)
            ->where('education_level_id', $levels['A2']->id)
            ->where('bucket_code', 'egp_optional')
            ->first();
        expect($egpBucketA2)->toBeNull();

        $egpMapping = StudyGroupSubject::query()
            ->where('study_group_id', $groups['AL_PM']->id)
            ->where('education_level_id', $levels['AS']->id)
            ->where('subject_id', $subjects['EGP']->id)
            ->firstOrFail();
        expect($egpMapping->default_qualification->value)->toBe('as_only');

        // Cross-track progressions seeded
        expect(EducationLevelProgression::query()->where('from_level_id', $levels['C8']->id)->where('to_level_id', $levels['C9']->id)->value('is_default'))->toBeTrue();
        expect(EducationLevelProgression::query()->where('from_level_id', $levels['C8']->id)->where('to_level_id', $levels['O1']->id)->value('is_default'))->toBeTrue();
        expect(EducationLevelProgression::query()->where('from_level_id', $levels['O2']->id)->where('to_level_id', $levels['O3']->id)->value('is_default'))->toBeFalse();
        expect(EducationLevelProgression::query()->where('from_level_id', $levels['O2']->id)->where('to_level_id', $levels['AS']->id)->value('is_default'))->toBeTrue();
        expect(EducationLevelProgression::query()->where('from_level_id', $levels['O2']->id)->where('to_level_id', $levels['I1']->id)->exists())->toBeTrue();
        expect(EducationLevelProgression::query()->where('from_level_id', $levels['C10']->id)->where('to_level_id', $levels['AS']->id)->exists())->toBeTrue();
    });
});

it('applies Class to Grade terminology override only when organization has no national institution', function (): void {
    $cambridgeOrg = Organization::factory()->create();
    inTenant($cambridgeOrg, static function (): void {
        $inst = Institution::factory()->create([
            'type' => InstitutionType::School,
            'curriculum' => InstitutionCurriculum::Cambridge,
        ]);

        $res = app(ApplyAcademicTemplate::class)->execute($inst);
        expect($res->terminologyOverridden)->toBeTrue();

        expect(TranslationOverride::query()->where('locale', 'en')->where('translation_key', 'terms.class')->value('value'))->toBe('Grade');
        expect(TranslationOverride::query()->where('locale', 'ur')->where('translation_key', 'terms.class')->value('value'))->toBe('گریڈ');
    });

    $mixedOrg = Organization::factory()->create();
    inTenant($mixedOrg, static function (): void {
        Institution::factory()->create([
            'type' => InstitutionType::School,
            'curriculum' => InstitutionCurriculum::National,
            'is_active' => true,
        ]);
        $cambridgeInst = Institution::factory()->create([
            'type' => InstitutionType::School,
            'curriculum' => InstitutionCurriculum::Cambridge,
        ]);

        $res = app(ApplyAcademicTemplate::class)->execute($cambridgeInst);
        expect($res->terminologyOverridden)->toBeFalse()
            ->and($res->note)->not->toBeNull();
        expect(TranslationOverride::query()->where('translation_key', 'terms.class')->count())->toBe(0);
    });
});
