<?php

declare(strict_types=1);

namespace Modules\Academic\Contributions;

use Modules\Academic\Actions\CreateSubject;
use Modules\Academic\Actions\UpdateSubject;
use Modules\Academic\Definitions\Templates\Subjects as SubjectTemplates;
use Modules\Academic\Enums\SubjectType;
use Modules\Academic\Models\Subject;
use Modules\Academic\Services\SubjectComponentsValidator;
use Modules\Core\Contracts\ImportExport\ImportDefinition;
use Modules\Core\Data\ImportExport\CreatedRecordRef;
use Modules\Core\Data\ImportExport\DuplicateMatch;
use Modules\Core\Data\ImportExport\ImportColumn;
use Modules\Core\Data\ImportExport\ImportContext;
use Modules\Core\Data\ImportExport\RowResult;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Support\Authorization\InstitutionScope;
use Modules\Identity\Models\User;
use Modules\Organization\Models\Department;
use Modules\Organization\Models\Institution;

final class SubjectsImportDefinition implements ImportDefinition
{
    /** @var array<string, array<string, Institution>> */
    private array $institutionCache = [];

    /** @var array<int, array<string, Department>> */
    private array $departmentCache = [];

    /** @var array<int, User|null> */
    private array $userCache = [];

    public function __construct(
        private readonly CreateSubject $createSubject,
        private readonly UpdateSubject $updateSubject,
        private readonly SubjectComponentsValidator $componentsValidator,
        private readonly InstitutionScope $institutionScope,
    ) {}

    public function key(): string
    {
        return 'subjects';
    }

    public function permission(): string
    {
        return 'academic.subject.import';
    }

    public function labelKey(): string
    {
        return 'academic::screens.imports.subjects.label';
    }

    public function descriptionKey(): string
    {
        return 'academic::screens.imports.subjects.description';
    }

    public function columns(): array
    {
        return [
            new ImportColumn(
                key: 'institution_name',
                labelEn: 'Institution name',
                labelUr: 'تعلیمی ادارے کا نام',
                required: false,
                type: 'string',
                sample: 'Main School',
                helpEn: 'Required when the organization has more than one institution.',
                helpUr: 'جب تنظیم میں ایک سے زیادہ تعلیمی ادارے ہوں تو لازمی ہے۔',
                aliases: ['institution', 'institution_name', 'institution name', 'ادارہ', 'تعلیمی ادارہ'],
            ),
            new ImportColumn(
                key: 'code',
                labelEn: 'Subject code',
                labelUr: 'مضمون کوڈ',
                required: true,
                type: 'string',
                sample: 'PHY',
                helpEn: 'Unique short code per institution (max 20 characters).',
                helpUr: 'فی ادارہ منفرد کوڈ (زیادہ سے زیادہ 20 حروف)۔',
                aliases: ['code', 'subject_code', 'subject code', 'کوڈ'],
            ),
            new ImportColumn(
                key: 'name',
                labelEn: 'English name',
                labelUr: 'انگریزی نام',
                required: true,
                type: 'string',
                sample: 'Physics',
                helpEn: 'Subject name in English.',
                helpUr: 'مضمون کا نام انگریزی میں۔',
                aliases: ['name', 'english name', 'subject name', 'نام'],
            ),
            new ImportColumn(
                key: 'name_ur',
                labelEn: 'Urdu name',
                labelUr: 'اردو نام',
                required: true,
                type: 'string',
                sample: 'طبیعیات',
                helpEn: 'Subject name in Urdu.',
                helpUr: 'مضمون کا نام اردو میں۔',
                aliases: ['name_ur', 'name ur', 'urdu name', 'اردو نام'],
            ),
            new ImportColumn(
                key: 'type',
                labelEn: 'Subject type',
                labelUr: 'مضمون کی قسم',
                required: true,
                type: 'enum',
                allowedValues: array_map(static fn (SubjectType $case): string => $case->value, SubjectType::cases()),
                sample: 'theory_practical',
                helpEn: 'theory, practical, or theory_practical.',
                helpUr: 'نظری (theory)، عملی (practical)، یا نظری و عملی (theory_practical)۔',
                aliases: ['type', 'subject_type', 'قسم'],
            ),
            new ImportColumn(
                key: 'components',
                labelEn: 'Components',
                labelUr: 'اجزاء',
                required: false,
                type: 'string',
                sample: 'TH:75,PR:25',
                helpEn: 'Compact form TH:75,PR:25 or JSON array. Leave blank for type default.',
                helpUr: 'مختصر شکل TH:75,PR:25 یا JSON۔ خالی چھوڑنے پر طے شدہ اجزاء استعمال ہوں گے۔',
                aliases: ['components', 'default_components', 'اجزاء'],
            ),
            new ImportColumn(
                key: 'is_board_subject',
                labelEn: 'Board subject',
                labelUr: 'بورڈ مضمون',
                required: false,
                type: 'boolean',
                sample: 'yes',
                helpEn: 'yes or no.',
                helpUr: 'yes یا no۔',
                aliases: ['is_board_subject', 'board', 'board subject', 'بورڈ'],
            ),
            new ImportColumn(
                key: 'department_name',
                labelEn: 'Department',
                labelUr: 'شعبہ',
                required: false,
                type: 'string',
                sample: 'Science',
                helpEn: 'Optional department name.',
                helpUr: 'اختیاری شعبے کا نام۔',
                aliases: ['department', 'department_name', 'شعبہ'],
            ),
            new ImportColumn(
                key: 'is_active',
                labelEn: 'Active',
                labelUr: 'فعال',
                required: false,
                type: 'boolean',
                sample: 'yes',
                helpEn: 'yes or no (defaults to yes).',
                helpUr: 'yes یا no (طے شدہ yes)۔',
                aliases: ['is_active', 'active', 'فعال'],
            ),
        ];
    }

    public function uniquenessKeys(): array
    {
        return [
            ['institution_name', 'code'],
        ];
    }

    public function supportsUpdateMode(): bool
    {
        return true;
    }

    public function validateRow(array $row, ImportContext $context): RowResult
    {
        $errors = [];
        $warnings = [];
        $displayData = [];
        $locale = $context->locale === 'ur' ? 'ur' : 'en';

        $institutionName = $this->cleanString($row['institution_name'] ?? null);
        $code = $this->cleanString($row['code'] ?? null);
        $code = $code !== null ? strtoupper($code) : null;
        $name = $this->cleanString($row['name'] ?? null);
        $nameUr = $this->cleanString($row['name_ur'] ?? null);
        $typeRaw = $this->cleanString($row['type'] ?? null);
        $type = $typeRaw !== null ? SubjectType::tryFrom(strtolower($typeRaw)) : null;
        $componentsRaw = $this->cleanString($row['components'] ?? null);
        $departmentName = $this->cleanString($row['department_name'] ?? null);

        $institution = $this->resolveInstitution($context, $institutionName);
        if (! $institution instanceof Institution) {
            $errors[] = [
                'column' => 'institution_name',
                'message' => __('academic::screens.imports.subjects.errors.institution_required', [], $locale),
            ];
        } else {
            $displayData['institution_name'] = $locale === 'ur' && is_string($institution->name_ur) && $institution->name_ur !== ''
                ? $institution->name_ur
                : $institution->name;
        }

        if ($code !== null && (strlen($code) > 20 || preg_match('/^[A-Z0-9_-]+$/', $code) !== 1)) {
            $errors[] = [
                'column' => 'code',
                'message' => __('academic::screens.imports.subjects.errors.invalid_code', ['code' => $code], $locale),
            ];
        }

        if ($typeRaw !== null && ! $type instanceof SubjectType) {
            $errors[] = [
                'column' => 'type',
                'message' => __('academic::screens.imports.subjects.errors.invalid_type', ['value' => $typeRaw], $locale),
            ];
        } elseif ($type instanceof SubjectType) {
            $displayData['type'] = $type->label();
        }

        $parsedComponents = null;
        if ($componentsRaw !== null) {
            try {
                $parsedComponents = $this->componentsValidator->parseInput($componentsRaw);
            } catch (DomainRuleViolation $e) {
                $errors[] = [
                    'column' => 'components',
                    'message' => __($e->translationKey(), $e->context(), $locale),
                ];
            }
        } elseif ($type instanceof SubjectType) {
            $parsedComponents = $this->defaultComponentsForType($type);
        }

        if ($departmentName !== null) {
            $department = $this->resolveDepartment($context->organizationId, $departmentName);
            if (! $department instanceof Department) {
                $errors[] = [
                    'column' => 'department_name',
                    'message' => __('academic::screens.imports.subjects.errors.department_not_found', ['name' => $departmentName], $locale),
                ];
            } else {
                $displayData['department_name'] = $locale === 'ur' && is_string($department->name_ur) && $department->name_ur !== ''
                    ? $department->name_ur
                    : $department->name;
            }
        }

        return new RowResult(
            errors: $errors,
            warnings: $warnings,
            normalizedData: [
                'institution_name' => $institution instanceof Institution ? $institution->name : $institutionName,
                'code' => $code,
                'name' => $name,
                'name_ur' => $nameUr,
                'type' => $type instanceof SubjectType ? $type->value : $typeRaw,
                'components' => $parsedComponents !== null ? json_encode($parsedComponents, JSON_UNESCAPED_UNICODE) : $componentsRaw,
                'is_board_subject' => $this->toBool($row['is_board_subject'] ?? null, false),
                'department_name' => $departmentName,
                'is_active' => $this->toBool($row['is_active'] ?? null, true),
            ],
            displayData: $displayData,
        );
    }

    public function findDuplicate(array $row, ImportContext $context): ?DuplicateMatch
    {
        $locale = $context->locale === 'ur' ? 'ur' : 'en';
        $code = $this->cleanString($row['code'] ?? null);
        if ($code === null) {
            return null;
        }

        $institution = $this->resolveInstitution($context, $this->cleanString($row['institution_name'] ?? null));
        if (! $institution instanceof Institution) {
            return null;
        }

        $code = strtoupper($code);
        $exists = Subject::query()
            ->withTrashed()
            ->where('institution_id', $institution->id)
            ->where('code', $code)
            ->exists();

        if (! $exists) {
            return null;
        }

        return new DuplicateMatch(
            scope: 'database',
            key: 'code',
            value: $code,
            message: $context->updateExisting
                ? __('academic::screens.imports.subjects.warnings.will_update', ['code' => $code], $locale)
                : __('academic::screens.imports.subjects.errors.duplicate_code', ['code' => $code], $locale),
        );
    }

    public function commitRow(array $row, ImportContext $context): CreatedRecordRef
    {
        $institution = $this->resolveInstitution($context, $this->cleanString($row['institution_name'] ?? null));
        if (! $institution instanceof Institution) {
            throw new DomainRuleViolation(
                errorCode: 'academic.institution_required',
                translationKey: 'academic::screens.imports.subjects.errors.institution_required',
            );
        }

        $code = strtoupper($this->cleanString($row['code'] ?? null) ?? '');
        $name = $this->cleanString($row['name'] ?? null) ?? '';
        $nameUr = $this->cleanString($row['name_ur'] ?? null) ?? $name;
        $type = SubjectType::from(strtolower($this->cleanString($row['type'] ?? null) ?? 'theory'));
        $componentsRaw = $this->cleanString($row['components'] ?? null);
        $components = $componentsRaw !== null
            ? $this->componentsValidator->parseInput($componentsRaw)
            : $this->defaultComponentsForType($type);

        $departmentName = $this->cleanString($row['department_name'] ?? null);
        $departmentId = null;
        if ($departmentName !== null) {
            $dept = $this->resolveDepartment($context->organizationId, $departmentName);
            $departmentId = $dept !== null ? (int) $dept->id : null;
        }

        /** @var Subject|null $existing */
        $existing = Subject::query()
            ->withTrashed()
            ->where('institution_id', $institution->id)
            ->where('code', $code)
            ->first();

        $payload = [
            'code' => $code,
            'name' => $name,
            'name_ur' => $nameUr,
            'type' => $type,
            'default_components' => $components,
            'is_board_subject' => $this->toBool($row['is_board_subject'] ?? null, false),
            'department_id' => $departmentId,
            'is_active' => $this->toBool($row['is_active'] ?? null, true),
        ];

        $reason = "Imported via job {$context->importJobUuid}";

        if ($existing instanceof Subject && $context->updateExisting) {
            if ($existing->trashed()) {
                $existing->restore();
            }
            $subject = $this->updateSubject->execute($existing, $payload, $context->userId, $reason);
        } else {
            $subject = $this->createSubject->execute($institution, $payload, $context->userId, $reason);
        }

        return new CreatedRecordRef(
            type: 'subject',
            id: (int) $subject->id,
            uuid: $subject->uuid,
        );
    }

    public function afterCommitRow(CreatedRecordRef $record, array $row, ImportContext $context): void {}

    /**
     * @return list<array{code: string, name: string, max: int}>
     */
    private function defaultComponentsForType(SubjectType $type): array
    {
        return match ($type) {
            SubjectType::TheoryPractical => SubjectTemplates::theoryPracticalComponents(),
            SubjectType::Practical => [['code' => 'PR', 'name' => 'Practical', 'max' => 100]],
            SubjectType::Theory => SubjectTemplates::theoryComponents(),
        };
    }

    private function resolveInstitution(ImportContext $context, ?string $name): ?Institution
    {
        $organizationId = $context->organizationId;
        $userId = $context->userId;
        $cacheKey = $organizationId.':'.$userId;

        if (! isset($this->institutionCache[$cacheKey])) {
            $this->institutionCache = [];
            $this->departmentCache = [];
            $this->institutionCache[$cacheKey] = [];

            if (! array_key_exists($userId, $this->userCache)) {
                $this->userCache[$userId] = User::query()
                    ->where('organization_id', $organizationId)
                    ->find($userId);
            }
            $user = $this->userCache[$userId];
            $allowedIds = $user instanceof User
                ? $this->institutionScope->allowedInstitutionIds($user, $this->permission())
                : [];

            if ($allowedIds !== []) {
                $query = Institution::query()->where('is_active', true)->orderBy('id');
                if ($allowedIds !== null) {
                    $query->whereIn('id', $allowedIds);
                }

                foreach ($query->get() as $institution) {
                    $this->institutionCache[$cacheKey][mb_strtolower($institution->name)] = $institution;
                    if (is_string($institution->name_ur) && $institution->name_ur !== '') {
                        $this->institutionCache[$cacheKey][mb_strtolower($institution->name_ur)] = $institution;
                    }
                }
            }
        }

        $bucket = $this->institutionCache[$cacheKey];
        if ($name !== null) {
            return $bucket[mb_strtolower($name)] ?? null;
        }

        $unique = [];
        foreach ($bucket as $inst) {
            $unique[(int) $inst->id] = $inst;
        }

        return count($unique) === 1 ? reset($unique) : null;
    }

    private function resolveDepartment(int $organizationId, string $name): ?Department
    {
        if (! isset($this->departmentCache[$organizationId])) {
            $this->departmentCache[$organizationId] = [];
            foreach (Department::query()->get() as $department) {
                $this->departmentCache[$organizationId][mb_strtolower($department->name)] = $department;
                if (is_string($department->name_ur) && $department->name_ur !== '') {
                    $this->departmentCache[$organizationId][mb_strtolower($department->name_ur)] = $department;
                }
            }
        }

        return $this->departmentCache[$organizationId][mb_strtolower($name)] ?? null;
    }

    private function cleanString(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function toBool(mixed $value, bool $default): bool
    {
        if ($value === null || $value === '') {
            return $default;
        }
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower(trim((string) $value)), ['1', 'yes', 'true'], true);
    }
}
