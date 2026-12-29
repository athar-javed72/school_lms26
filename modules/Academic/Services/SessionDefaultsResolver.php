<?php

declare(strict_types=1);

namespace Modules\Academic\Services;

use Carbon\CarbonImmutable;
use Modules\Academic\Enums\AcademicTrack;
use Modules\Academic\Models\AcademicSession;
use Modules\Core\Contracts\SettingReader;
use Modules\Core\Tenancy\Tenancy;
use Modules\Organization\Enums\InstitutionType;
use Modules\Organization\Models\Institution;

/**
 * Resolves default academic session dates from the academic.session_defaults setting
 * (DEC-74 school 1 Apr–31 Mar, college 1 Sep–31 Aug; DEC-87 cambridge 1 Aug–31 Jul).
 */
final class SessionDefaultsResolver
{
    public function __construct(
        private readonly SettingReader $settings,
    ) {}

    /**
     * @return array<string, array{
     *     start_month: int,
     *     start_day: int,
     *     end_month: int,
     *     end_day: int,
     *     admission_open_month: int,
     *     admission_open_day: int,
     *     admission_close_month: int,
     *     admission_close_day: int,
     *     promotion_month: int,
     *     promotion_day: int,
     *     working_days: list<string>
     * }>
     */
    public static function defaultMatrix(): array
    {
        return [
            'school' => [
                'start_month' => 4,
                'start_day' => 1,
                'end_month' => 3,
                'end_day' => 31,
                'admission_open_month' => 2,
                'admission_open_day' => 1,
                'admission_close_month' => 4,
                'admission_close_day' => 30,
                'promotion_month' => 3,
                'promotion_day' => 31,
                'working_days' => ['mon', 'tue', 'wed', 'thu', 'fri'],
            ],
            'college' => [
                'start_month' => 9,
                'start_day' => 1,
                'end_month' => 8,
                'end_day' => 31,
                'admission_open_month' => 8,
                'admission_open_day' => 1,
                'admission_close_month' => 9,
                'admission_close_day' => 30,
                'promotion_month' => 8,
                'promotion_day' => 31,
                'working_days' => ['mon', 'tue', 'wed', 'thu', 'fri'],
            ],
            'school_and_college' => [
                'start_month' => 4,
                'start_day' => 1,
                'end_month' => 3,
                'end_day' => 31,
                'admission_open_month' => 2,
                'admission_open_day' => 1,
                'admission_close_month' => 4,
                'admission_close_day' => 30,
                'promotion_month' => 3,
                'promotion_day' => 31,
                'working_days' => ['mon', 'tue', 'wed', 'thu', 'fri'],
            ],
            'cambridge' => [
                'start_month' => 8,
                'start_day' => 1,
                'end_month' => 7,
                'end_day' => 31,
                'admission_open_month' => 5,
                'admission_open_day' => 1,
                'admission_close_month' => 8,
                'admission_close_day' => 31,
                'promotion_month' => 7,
                'promotion_day' => 31,
                'working_days' => ['mon', 'tue', 'wed', 'thu', 'fri'],
            ],
        ];
    }

    public function suggestStartYear(Institution $institution, AcademicTrack $track): int
    {
        $compatibleTracks = $track === AcademicTrack::Common
            ? [AcademicTrack::Common->value, AcademicTrack::National->value, AcademicTrack::Cambridge->value]
            : [$track->value, AcademicTrack::Common->value];

        /** @var AcademicSession|null $latest */
        $latest = AcademicSession::query()
            ->where('institution_id', $institution->id)
            ->whereIn('track', $compatibleTracks)
            ->orderByDesc('starts_on')
            ->orderByDesc('id')
            ->first();

        if ($latest instanceof AcademicSession) {
            return $latest->starts_on->year + 1;
        }

        $timezone = Tenancy::current()->timezone;
        $today = CarbonImmutable::now(is_string($timezone) && $timezone !== '' ? $timezone : 'Asia/Karachi')->startOfDay();
        $spec = $this->profileSpec($institution, $track);
        $startMonth = max(1, min(12, (int) ($spec['start_month'] ?? 4)));
        $startDay = max(1, min(31, (int) ($spec['start_day'] ?? 1)));
        $candidateStart = $this->safeDate($today->year, $startMonth, $startDay);

        return $today->toDateString() >= $candidateStart->toDateString()
            ? $today->year
            : $today->year - 1;
    }

    /**
     * @return array{
     *     starts_on: CarbonImmutable,
     *     ends_on: CarbonImmutable,
     *     admission_opens_on: CarbonImmutable,
     *     admission_closes_on: CarbonImmutable,
     *     promotion_date: CarbonImmutable,
     *     suggested_name: string
     * }
     */
    public function resolveDates(Institution $institution, AcademicTrack $track, int $startYear): array
    {
        $spec = $this->profileSpec($institution, $track);

        $startMonth = max(1, min(12, (int) ($spec['start_month'] ?? 4)));
        $startDay = max(1, min(31, (int) ($spec['start_day'] ?? 1)));
        $endMonth = max(1, min(12, (int) ($spec['end_month'] ?? 3)));
        $endDay = max(1, min(31, (int) ($spec['end_day'] ?? 31)));

        $startsOn = $this->safeDate($startYear, $startMonth, $startDay);
        $endYear = ($endMonth < $startMonth || ($endMonth === $startMonth && $endDay <= $startDay))
            ? $startYear + 1
            : $startYear;
        $endsOn = $this->safeDate($endYear, $endMonth, $endDay);

        $admOpenMonth = max(1, min(12, (int) ($spec['admission_open_month'] ?? $startMonth)));
        $admOpenDay = max(1, min(31, (int) ($spec['admission_open_day'] ?? 1)));
        $admOpenYear = $admOpenMonth > $startMonth + 4 ? $startYear - 1 : $startYear;
        $admissionOpensOn = $this->safeDate($admOpenYear, $admOpenMonth, $admOpenDay);

        $admCloseMonth = max(1, min(12, (int) ($spec['admission_close_month'] ?? $startMonth)));
        $admCloseDay = max(1, min(31, (int) ($spec['admission_close_day'] ?? 30)));
        $admCloseYear = $admCloseMonth < $admOpenMonth ? $admOpenYear + 1 : $admOpenYear;
        $admissionClosesOn = $this->safeDate($admCloseYear, $admCloseMonth, $admCloseDay);

        $promoMonth = max(1, min(12, (int) ($spec['promotion_month'] ?? $endMonth)));
        $promoDay = max(1, min(31, (int) ($spec['promotion_day'] ?? $endDay)));
        $promoYear = $promoMonth < $startMonth ? $startYear + 1 : $startYear;
        $promotionDate = $this->safeDate($promoYear, $promoMonth, $promoDay);

        return [
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
            'admission_opens_on' => $admissionOpensOn,
            'admission_closes_on' => $admissionClosesOn,
            'promotion_date' => $promotionDate,
            'suggested_name' => sprintf('%d-%d', $startYear, $startYear + 1),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function profileSpec(Institution $institution, AcademicTrack $track): array
    {
        $configured = $this->settings->getForInstitution('academic.session_defaults', (int) $institution->id, self::defaultMatrix());
        $matrix = is_array($configured) ? array_replace(self::defaultMatrix(), $configured) : self::defaultMatrix();

        $profileKey = $track === AcademicTrack::Cambridge
            ? 'cambridge'
            : match ($institution->type) {
                InstitutionType::College => 'college',
                InstitutionType::SchoolAndCollege => 'school_and_college',
                InstitutionType::School => 'school',
            };

        return is_array($matrix[$profileKey] ?? null) ? $matrix[$profileKey] : self::defaultMatrix()[$profileKey];
    }

    private function safeDate(int $year, int $month, int $day): CarbonImmutable
    {
        $first = CarbonImmutable::create($year, $month, 1, 0, 0, 0, 'UTC');

        return $first->day(min($day, $first->daysInMonth));
    }
}
