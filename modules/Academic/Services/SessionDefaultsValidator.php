<?php

declare(strict_types=1);

namespace Modules\Academic\Services;

use Modules\Core\Contracts\SettingValueValidator;
use Modules\Core\Exceptions\DomainRuleViolation;

/**
 * Validates academic.session_defaults matrix submitted from Settings (no raw JSON).
 */
final class SessionDefaultsValidator implements SettingValueValidator
{
    /** @var list<string> */
    public const PROFILES = ['school', 'college', 'school_and_college', 'cambridge'];

    /** @var list<string> */
    public const DATE_FIELDS = ['start', 'end', 'admission_open', 'admission_close', 'promotion'];

    /** @var list<string> */
    public const WEEKDAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    /** @var array<int, int> */
    private const MAX_DAYS_BY_MONTH = [
        1 => 31,
        2 => 29,
        3 => 31,
        4 => 30,
        5 => 31,
        6 => 30,
        7 => 31,
        8 => 31,
        9 => 30,
        10 => 31,
        11 => 30,
        12 => 31,
    ];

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
    public function validate(mixed $value): array
    {
        if (! is_array($value)) {
            $this->fail('invalid_session_defaults');
        }

        $normalized = [];

        foreach (self::PROFILES as $profile) {
            $entry = $value[$profile] ?? null;
            if (! is_array($entry)) {
                $this->fail('invalid_session_defaults', ['profile' => $profile]);
            }

            $row = [];
            foreach (self::DATE_FIELDS as $field) {
                $monthRaw = $entry[$field.'_month'] ?? null;
                $dayRaw = $entry[$field.'_day'] ?? null;

                if (! is_numeric($monthRaw) || ! is_numeric($dayRaw)) {
                    $this->fail('invalid_session_defaults_date', [
                        'profile' => __('academic::settings.profiles.'.$profile),
                        'field' => __('academic::settings.dates.'.$field),
                    ]);
                }

                $month = (int) $monthRaw;
                $day = (int) $dayRaw;
                if ((string) $month !== trim((string) $monthRaw) || (string) $day !== trim((string) $dayRaw)) {
                    $this->fail('invalid_session_defaults_date', [
                        'profile' => __('academic::settings.profiles.'.$profile),
                        'field' => __('academic::settings.dates.'.$field),
                    ]);
                }

                if ($month < 1 || $month > 12) {
                    $this->fail('invalid_session_defaults_date', [
                        'profile' => __('academic::settings.profiles.'.$profile),
                        'field' => __('academic::settings.dates.'.$field),
                    ]);
                }

                $maxDay = self::MAX_DAYS_BY_MONTH[$month];
                if ($day < 1 || $day > $maxDay) {
                    $this->fail('invalid_session_defaults_date', [
                        'profile' => __('academic::settings.profiles.'.$profile),
                        'field' => __('academic::settings.dates.'.$field),
                    ]);
                }

                $row[$field.'_month'] = $month;
                $row[$field.'_day'] = $day;
            }

            $workingRaw = $entry['working_days'] ?? null;
            if (! is_array($workingRaw)) {
                $this->fail('invalid_session_defaults_days', [
                    'profile' => __('academic::settings.profiles.'.$profile),
                ]);
            }

            $selectedDays = [];
            foreach ($workingRaw as $day) {
                if (! is_string($day)) {
                    $this->fail('invalid_session_defaults_days', [
                        'profile' => __('academic::settings.profiles.'.$profile),
                    ]);
                }
                $dayCode = strtolower(trim($day));
                if (! in_array($dayCode, self::WEEKDAYS, true)) {
                    $this->fail('invalid_session_defaults_days', [
                        'profile' => __('academic::settings.profiles.'.$profile),
                    ]);
                }
                $selectedDays[$dayCode] = true;
            }

            $orderedDays = array_values(array_filter(
                self::WEEKDAYS,
                static fn (string $code): bool => isset($selectedDays[$code]),
            ));

            if ($orderedDays === []) {
                $this->fail('invalid_session_defaults_days', [
                    'profile' => __('academic::settings.profiles.'.$profile),
                ]);
            }

            $row['working_days'] = $orderedDays;
            $normalized[$profile] = [
                'start_month' => $row['start_month'],
                'start_day' => $row['start_day'],
                'end_month' => $row['end_month'],
                'end_day' => $row['end_day'],
                'admission_open_month' => $row['admission_open_month'],
                'admission_open_day' => $row['admission_open_day'],
                'admission_close_month' => $row['admission_close_month'],
                'admission_close_day' => $row['admission_close_day'],
                'promotion_month' => $row['promotion_month'],
                'promotion_day' => $row['promotion_day'],
                'working_days' => $orderedDays,
            ];
        }

        return $normalized;
    }

    /**
     * @param  array<string, scalar>  $context
     */
    private function fail(string $key, array $context = []): never
    {
        throw new DomainRuleViolation(
            errorCode: 'academic.'.$key,
            translationKey: 'academic::errors.'.$key,
            context: $context,
        );
    }
}
