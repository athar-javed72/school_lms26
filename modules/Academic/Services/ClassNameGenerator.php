<?php

declare(strict_types=1);

namespace Modules\Academic\Services;

use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Models\StudyGroupLevel;
use Modules\Core\Contracts\SettingReader;

/**
 * Owner Decision B: generates editable English and Urdu academic class display names
 * using academic.class_name_pattern (default "{level} {group}").
 */
final class ClassNameGenerator
{
    public const DEFAULT_PATTERN = '{level} {group}';

    public function __construct(
        private readonly SettingReader $settings,
    ) {}

    /**
     * @return array{name: string, name_ur: string}
     */
    public function generate(EducationLevel $level, StudyGroup $group): array
    {
        $configured = $this->settings->getForInstitution(
            'academic.class_name_pattern',
            (int) $level->institution_id,
            self::DEFAULT_PATTERN,
        );
        $pattern = is_string($configured) && trim($configured) !== ''
            ? $configured
            : self::DEFAULT_PATTERN;

        $omitGroup = $this->shouldOmitGroup($level, $group);

        return [
            'name' => mb_substr($this->format($pattern, $level->displayName('en'), $omitGroup ? '' : $group->shortDisplayName('en')), 0, 100),
            'name_ur' => mb_substr($this->format($pattern, $level->displayName('ur'), $omitGroup ? '' : $group->shortDisplayName('ur')), 0, 100),
        ];
    }

    public function shouldOmitGroup(EducationLevel $level, StudyGroup $group): bool
    {
        if ($group->is_system) {
            return true;
        }

        // Count all non-deleted study groups mapped to this level (active or not).
        $mappedCount = StudyGroupLevel::query()
            ->where('education_level_id', $level->id)
            ->whereIn('study_group_id', StudyGroup::query()->select('id'))
            ->distinct()
            ->count('study_group_id');

        return $mappedCount <= 1;
    }

    private function format(string $pattern, string $levelName, string $groupName): string
    {
        $rendered = str_replace(
            ['{level}', '{group}'],
            [trim($levelName), trim($groupName)],
            $pattern,
        );

        if (trim($groupName) === '') {
            // Remove empty wrapping brackets or dangling separators around an omitted group token.
            $rendered = (string) preg_replace('/\(\s*\)|\[\s*\]/', '', $rendered);
            $rendered = (string) preg_replace('/\s{2,}/', ' ', $rendered);
            $rendered = trim($rendered, " \t\n\r\0\x0B-/·—,:");
        } else {
            $rendered = (string) preg_replace('/\s{2,}/', ' ', $rendered);
            $rendered = trim($rendered);
        }

        return $rendered;
    }
}
