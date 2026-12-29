<?php

declare(strict_types=1);

namespace Modules\Academic\Contributions;

use Modules\Academic\Actions\CreateAcademicClass;
use Modules\Academic\Actions\CreateSection;
use Modules\Academic\Actions\UpdateSection;
use Modules\Academic\Enums\SectionWing;
use Modules\Academic\Enums\SessionStatus;
use Modules\Academic\Models\AcademicClass;
use Modules\Academic\Models\AcademicSession;
use Modules\Academic\Models\EducationLevel;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\StudyGroup;
use Modules\Academic\Services\AcademicCompatibilityValidator;
use Modules\Core\Contracts\Authorization\PermissionChecker;
use Modules\Core\Contracts\ImportExport\ImportDefinition;
use Modules\Core\Data\ImportExport\CreatedRecordRef;
use Modules\Core\Data\ImportExport\DuplicateMatch;
use Modules\Core\Data\ImportExport\ImportColumn;
use Modules\Core\Data\ImportExport\ImportContext;
use Modules\Core\Data\ImportExport\RowResult;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;
use Modules\Organization\Enums\BranchStatus;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Room;
use Modules\Organization\Models\Shift;

/**
 * Owner Decision M: imports classes and sections (one row = one section).
 */
final class ClassesAndSectionsImportDefinition implements ImportDefinition
{
    public function __construct(
        private readonly CreateAcademicClass $createClass,
        private readonly CreateSection $createSection,
        private readonly UpdateSection $updateSection,
        private readonly AcademicCompatibilityValidator $compatibility,
        private readonly PermissionChecker $permissions,
    ) {}

    public function key(): string
    {
        return 'classes_and_sections';
    }

    public function permission(): string
    {
        return 'academic.class.create';
    }

    public function labelKey(): string
    {
        return 'academic::screens.imports.classes_and_sections.label';
    }

    public function descriptionKey(): string
    {
        return 'academic::screens.imports.classes_and_sections.description';
    }

    public function columns(): array
    {
        return [
            new ImportColumn(
                key: 'branch_code',
                labelEn: 'Branch code',
                labelUr: 'شاخ کوڈ',
                required: true,
                type: 'string',
                sample: 'MAIN',
                helpEn: 'Active branch code in your organization.',
                helpUr: 'تنظیم میں فعال شاخ کا کوڈ۔',
                aliases: ['branch_code', 'branch code', 'branch', 'شاخ کوڈ', 'شاخ'],
            ),
            new ImportColumn(
                key: 'session_name',
                labelEn: 'Session name',
                labelUr: 'سیشن کا نام',
                required: true,
                type: 'string',
                sample: '2026-2027',
                helpEn: 'Planning or active session name for the institution.',
                helpUr: 'منصوبہ بندی یا فعال سیشن کا نام۔',
                aliases: ['session_name', 'session name', 'session', 'سیشن'],
            ),
            new ImportColumn(
                key: 'level_code',
                labelEn: 'Level code',
                labelUr: 'درجہ کوڈ',
                required: true,
                type: 'string',
                sample: 'C9',
                helpEn: 'Education level code (e.g. C5, C9, O1, AS).',
                helpUr: 'تعلیمی درجے کا کوڈ (مثال: C5، C9، O1، AS)۔',
                aliases: ['level_code', 'level code', 'level', 'درجہ کوڈ', 'درجہ'],
            ),
            new ImportColumn(
                key: 'group_code',
                labelEn: 'Group code',
                labelUr: 'گروپ کوڈ',
                required: true,
                type: 'string',
                sample: 'MSCI',
                helpEn: 'Study group code (e.g. GEN, MSCI, OLVL, AL_PM).',
                helpUr: 'اسٹڈی گروپ کوڈ (مثال: GEN، MSCI، OLVL، AL_PM)۔',
                aliases: ['group_code', 'group code', 'group', 'گروپ کوڈ', 'گروپ'],
            ),
            new ImportColumn(
                key: 'class_name',
                labelEn: 'Class name',
                labelUr: 'جماعت کا نام',
                required: false,
                type: 'string',
                sample: 'Class 9 Science',
                helpEn: 'Optional display name; generated automatically when empty.',
                helpUr: 'اختیاری نام؛ خالی چھوڑنے پر خودکار نام بنے گا۔',
                aliases: ['class_name', 'class name', 'جماعت کا نام', 'جماعت'],
            ),
            new ImportColumn(
                key: 'section_name',
                labelEn: 'Section name',
                labelUr: 'سیکشن کا نام',
                required: true,
                type: 'string',
                sample: 'A',
                helpEn: 'Unique section name within the class.',
                helpUr: 'جماعت میں منفرد سیکشن کا نام۔',
                aliases: ['section_name', 'section name', 'section', 'سیکشن کا نام', 'سیکشن'],
            ),
            new ImportColumn(
                key: 'capacity',
                labelEn: 'Capacity',
                labelUr: 'گنجائش',
                required: true,
                type: 'integer',
                sample: '40',
                helpEn: 'Positive whole number (at least 1).',
                helpUr: 'مثبت عدد (کم از کم 1)۔',
                aliases: ['capacity', 'گنجائش'],
            ),
            new ImportColumn(
                key: 'shift_name',
                labelEn: 'Shift name',
                labelUr: 'شفٹ کا نام',
                required: false,
                type: 'string',
                sample: 'Morning',
                helpEn: 'Required only when the branch has more than one shift.',
                helpUr: 'صرف تب لازمی جب شاخ میں ایک سے زیادہ شفٹیں ہوں۔',
                aliases: ['shift_name', 'shift name', 'shift', 'شفٹ کا نام', 'شفٹ'],
            ),
            new ImportColumn(
                key: 'wing',
                labelEn: 'Wing',
                labelUr: 'ونگ',
                required: false,
                type: 'enum',
                allowedValues: ['boys', 'girls', 'combined'],
                sample: 'combined',
                helpEn: 'boys, girls, or combined. Required only when the branch has more than one wing.',
                helpUr: 'boys، girls، یا combined۔ صرف ایک سے زیادہ ونگ ہونے پر لازمی۔',
                aliases: ['wing', 'ونگ'],
            ),
            new ImportColumn(
                key: 'room_code',
                labelEn: 'Room code',
                labelUr: 'کمرہ کوڈ',
                required: false,
                type: 'string',
                sample: 'R-101',
                helpEn: 'Optional active room code in the same branch.',
                helpUr: 'اسی شاخ کے فعال کمرے کا اختیاری کوڈ۔',
                aliases: ['room_code', 'room code', 'room', 'کمرہ کوڈ', 'کمرہ'],
            ),
        ];
    }

    public function uniquenessKeys(): array
    {
        return [
            ['branch_code', 'session_name', 'level_code', 'group_code', 'section_name'],
        ];
    }

    public function supportsUpdateMode(): bool
    {
        return true;
    }

    public function validateRow(array $row, ImportContext $context): RowResult
    {
        $locale = $context->locale === 'ur' ? 'ur' : 'en';
        $errors = [];
        $displayData = [];

        $branchCode = $this->cleanString($row['branch_code'] ?? null);
        $sessionName = $this->cleanString($row['session_name'] ?? null);
        $levelCode = strtoupper($this->cleanString($row['level_code'] ?? null) ?? '');
        $groupCode = strtoupper($this->cleanString($row['group_code'] ?? null) ?? '');
        $className = $this->cleanString($row['class_name'] ?? null);
        $sectionName = $this->cleanString($row['section_name'] ?? null);
        $capacityRaw = $row['capacity'] ?? null;
        $shiftName = $this->cleanString($row['shift_name'] ?? null);
        $wingRaw = $this->cleanString($row['wing'] ?? null);
        $roomCode = $this->cleanString($row['room_code'] ?? null);

        $branch = $this->resolveBranch($context, $branchCode);
        if (! $branch instanceof Branch) {
            $errors[] = [
                'column' => 'branch_code',
                'message' => __('academic::screens.imports.classes_and_sections.errors.branch_not_found', ['code' => $branchCode ?? ''], $locale),
            ];

            return new RowResult(
                errors: $errors,
                warnings: [],
                normalizedData: $this->normalized($row, null),
                displayData: $displayData,
            );
        }

        if (! $this->userCanManageBranch($context, (int) $branch->id)) {
            $errors[] = [
                'column' => 'branch_code',
                'message' => __('academic::screens.imports.classes_and_sections.errors.branch_forbidden', ['code' => $branch->code], $locale),
            ];

            return new RowResult(
                errors: $errors,
                warnings: [],
                normalizedData: $this->normalized($row, $branch),
                displayData: $displayData,
            );
        }

        $displayData['branch_code'] = $branch->name;

        $level = EducationLevel::query()
            ->where('institution_id', $branch->institution_id)
            ->where('code', $levelCode)
            ->first();
        if (! $level instanceof EducationLevel) {
            $errors[] = [
                'column' => 'level_code',
                'message' => __('academic::screens.imports.classes_and_sections.errors.level_not_found', ['code' => $levelCode], $locale),
            ];
        } else {
            $displayData['level_code'] = $level->displayName($locale);
        }

        $group = StudyGroup::query()
            ->where('institution_id', $branch->institution_id)
            ->where('code', $groupCode)
            ->first();
        if (! $group instanceof StudyGroup) {
            $errors[] = [
                'column' => 'group_code',
                'message' => __('academic::screens.imports.classes_and_sections.errors.group_not_found', ['code' => $groupCode], $locale),
            ];
        } else {
            $displayData['group_code'] = $group->displayName($locale);
        }

        $session = null;
        if ($sessionName !== null && $level instanceof EducationLevel) {
            $sessionResolution = $this->resolveSession((int) $branch->institution_id, $sessionName, $level);
            if ($sessionResolution['error'] !== null) {
                $errors[] = [
                    'column' => 'session_name',
                    'message' => __($sessionResolution['error'], ['name' => $sessionName], $locale),
                ];
            } else {
                $session = $sessionResolution['session'];
                $displayData['session_name'] = $session->name;
            }
        }

        if ($session instanceof AcademicSession && $group instanceof StudyGroup) {
            try {
                $this->compatibility->assertClassOfferingValid($branch, $session, $level, $group);
            } catch (DomainRuleViolation $e) {
                $errors[] = [
                    'column' => 'group_code',
                    'message' => __($e->translationKey(), $e->context(), $locale),
                ];
            }
        }

        if (! is_numeric($capacityRaw) || (int) $capacityRaw < 1 || (string) (int) $capacityRaw !== trim((string) $capacityRaw)) {
            $errors[] = [
                'column' => 'capacity',
                'message' => __('academic::errors.section_invalid_capacity', [], $locale),
            ];
        }

        $wingEnum = null;
        if ($wingRaw !== null) {
            $wingEnum = SectionWing::tryFrom(strtolower($wingRaw));
            if ($wingEnum === null) {
                $errors[] = [
                    'column' => 'wing',
                    'message' => __('academic::errors.wing_not_available', ['wing' => $wingRaw], $locale),
                ];
            }
        }
        if ($wingEnum !== null || $wingRaw === null) {
            try {
                $resolvedWing = $this->compatibility->resolveAndValidateWing($branch, $wingEnum);
                $displayData['wing'] = $resolvedWing->label();
            } catch (DomainRuleViolation $e) {
                $errors[] = [
                    'column' => 'wing',
                    'message' => __($e->translationKey(), $e->context(), $locale),
                ];
            }
        }

        $shift = null;
        if ($shiftName !== null) {
            $shift = $this->resolveShift($branch, $shiftName);
            if (! $shift instanceof Shift) {
                $errors[] = [
                    'column' => 'shift_name',
                    'message' => __('academic::screens.imports.classes_and_sections.errors.shift_not_found', ['name' => $shiftName], $locale),
                ];
            }
        }
        if ($shift instanceof Shift || $shiftName === null) {
            try {
                $resolvedShift = $this->compatibility->resolveAndValidateShift($branch, $shift);
                if ($resolvedShift instanceof Shift) {
                    $displayData['shift_name'] = $resolvedShift->name;
                }
            } catch (DomainRuleViolation $e) {
                $errors[] = [
                    'column' => 'shift_name',
                    'message' => __($e->translationKey(), $e->context(), $locale),
                ];
            }
        }

        if ($roomCode !== null) {
            $room = $this->resolveRoom($branch, $roomCode);
            if (! $room instanceof Room) {
                $errors[] = [
                    'column' => 'room_code',
                    'message' => __('academic::screens.imports.classes_and_sections.errors.room_not_found', ['code' => $roomCode], $locale),
                ];
            } else {
                $displayData['room_code'] = $room->code;
            }
        }

        if ($sectionName !== null && mb_strlen($sectionName) > 30) {
            $errors[] = [
                'column' => 'section_name',
                'message' => __('academic::errors.section_name_required', [], $locale),
            ];
        }

        return new RowResult(
            errors: $errors,
            warnings: [],
            normalizedData: [
                'branch_code' => $branch->code,
                'session_name' => $sessionName,
                'level_code' => $levelCode,
                'group_code' => $groupCode,
                'class_name' => $className,
                'section_name' => $sectionName,
                'capacity' => is_numeric($capacityRaw) ? (int) $capacityRaw : $capacityRaw,
                'shift_name' => $shiftName,
                'wing' => $wingEnum !== null ? $wingEnum->value : $wingRaw,
                'room_code' => $roomCode,
            ],
            displayData: $displayData,
        );
    }

    public function findDuplicate(array $row, ImportContext $context): ?DuplicateMatch
    {
        $locale = $context->locale === 'ur' ? 'ur' : 'en';
        $branch = $this->resolveBranch($context, $this->cleanString($row['branch_code'] ?? null));
        if (! $branch instanceof Branch || ! $this->userCanManageBranch($context, (int) $branch->id)) {
            return null;
        }

        $level = EducationLevel::query()
            ->where('institution_id', $branch->institution_id)
            ->where('code', strtoupper($this->cleanString($row['level_code'] ?? null) ?? ''))
            ->first();
        $group = StudyGroup::query()
            ->where('institution_id', $branch->institution_id)
            ->where('code', strtoupper($this->cleanString($row['group_code'] ?? null) ?? ''))
            ->first();
        $sessionName = $this->cleanString($row['session_name'] ?? null);
        $sectionName = $this->cleanString($row['section_name'] ?? null);

        if (! $level instanceof EducationLevel || ! $group instanceof StudyGroup || $sessionName === null || $sectionName === null) {
            return null;
        }

        $session = $this->resolveSession((int) $branch->institution_id, $sessionName, $level)['session'];
        if (! $session instanceof AcademicSession) {
            return null;
        }

        $class = AcademicClass::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $context->organizationId)
            ->where('branch_id', $branch->id)
            ->where('academic_session_id', $session->id)
            ->where('education_level_id', $level->id)
            ->where('study_group_id', $group->id)
            ->whereNull('deleted_at')
            ->first();

        if (! $class instanceof AcademicClass) {
            return null;
        }

        $exists = Section::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $context->organizationId)
            ->where('academic_class_id', $class->id)
            ->where('name', $sectionName)
            ->whereNull('deleted_at')
            ->exists();

        if (! $exists) {
            return null;
        }

        return new DuplicateMatch(
            scope: 'database',
            key: 'section_name',
            value: $sectionName,
            message: $context->updateExisting
                ? __('academic::screens.imports.classes_and_sections.warnings.will_update', ['section' => $sectionName], $locale)
                : __('academic::errors.section_name_exists', ['name' => $sectionName], $locale),
        );
    }

    public function commitRow(array $row, ImportContext $context): CreatedRecordRef
    {
        $branch = $this->resolveBranch($context, $this->cleanString($row['branch_code'] ?? null));
        if (! $branch instanceof Branch || ! $this->userCanManageBranch($context, (int) $branch->id)) {
            throw new DomainRuleViolation(
                errorCode: 'academic.import_branch_forbidden',
                translationKey: 'academic::screens.imports.classes_and_sections.errors.branch_forbidden',
                context: ['code' => $this->cleanString($row['branch_code'] ?? null) ?? ''],
            );
        }

        $levelCode = strtoupper($this->cleanString($row['level_code'] ?? null) ?? '');
        $groupCode = strtoupper($this->cleanString($row['group_code'] ?? null) ?? '');
        $sessionName = $this->cleanString($row['session_name'] ?? null) ?? '';
        $className = $this->cleanString($row['class_name'] ?? null);
        $sectionName = $this->cleanString($row['section_name'] ?? null) ?? '';
        $capacity = (int) ($row['capacity'] ?? 0);
        $shiftName = $this->cleanString($row['shift_name'] ?? null);
        $wingRaw = $this->cleanString($row['wing'] ?? null);
        $roomCode = $this->cleanString($row['room_code'] ?? null);

        $level = EducationLevel::query()
            ->where('institution_id', $branch->institution_id)
            ->where('code', $levelCode)
            ->firstOrFail();
        $group = StudyGroup::query()
            ->where('institution_id', $branch->institution_id)
            ->where('code', $groupCode)
            ->firstOrFail();

        $sessionResolution = $this->resolveSession((int) $branch->institution_id, $sessionName, $level);
        if (! $sessionResolution['session'] instanceof AcademicSession) {
            throw new DomainRuleViolation(
                errorCode: 'academic.import_session_invalid',
                translationKey: $sessionResolution['error'] ?? 'academic::screens.imports.classes_and_sections.errors.session_not_found',
                context: ['name' => $sessionName],
            );
        }
        $session = $sessionResolution['session'];

        $wing = $wingRaw !== null ? SectionWing::tryFrom(strtolower($wingRaw)) : null;
        $shift = $shiftName !== null ? $this->resolveShift($branch, $shiftName) : null;
        $room = $roomCode !== null ? $this->resolveRoom($branch, $roomCode) : null;

        $previousAllowed = Tenancy::current()->allowedBranchIds;
        $previousActive = Tenancy::current()->activeBranchId;
        Tenancy::current()->activeBranchId = (int) $branch->id;
        if (! in_array((int) $branch->id, $previousAllowed, true)) {
            Tenancy::current()->allowedBranchIds = [...$previousAllowed, (int) $branch->id];
        }

        try {
            $class = AcademicClass::query()
                ->where('branch_id', $branch->id)
                ->where('academic_session_id', $session->id)
                ->where('education_level_id', $level->id)
                ->where('study_group_id', $group->id)
                ->first();

            $reason = "Imported via job {$context->importJobUuid}";

            if (! $class instanceof AcademicClass) {
                $class = $this->createClass->execute(
                    branch: $branch,
                    session: $session,
                    level: $level,
                    group: $group,
                    data: $className !== null ? ['name' => $className] : [],
                    actorUserId: $context->userId,
                    reason: $reason,
                );
            }

            $existingSection = Section::query()
                ->where('academic_class_id', $class->id)
                ->where('name', $sectionName)
                ->first();

            if ($existingSection instanceof Section && $context->updateExisting) {
                // Owner Decision M: update mode changes ONLY capacity, shift, wing, and room.
                $section = $this->updateSection->execute(
                    section: $existingSection,
                    data: [
                        'capacity' => $capacity,
                        'shift' => $shift,
                        'wing' => $wing,
                        'room' => $room,
                    ],
                    actorUserId: $context->userId,
                    reason: $reason,
                );
            } else {
                $section = $this->createSection->execute(
                    class: $class,
                    data: [
                        'name' => $sectionName,
                        'capacity' => $capacity,
                        'shift' => $shift,
                        'wing' => $wing,
                        'room' => $room,
                    ],
                    actorUserId: $context->userId,
                    reason: $reason,
                );
            }
        } finally {
            Tenancy::current()->activeBranchId = $previousActive;
            Tenancy::current()->allowedBranchIds = $previousAllowed;
        }

        return new CreatedRecordRef(
            type: 'section',
            id: (int) $section->id,
            uuid: $section->uuid,
        );
    }

    public function afterCommitRow(CreatedRecordRef $record, array $row, ImportContext $context): void {}

    private function resolveBranch(ImportContext $context, ?string $code): ?Branch
    {
        if ($code === null) {
            return null;
        }

        return Branch::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $context->organizationId)
            ->where('status', BranchStatus::Active->value)
            ->whereNull('deleted_at')
            ->whereRaw('LOWER(code) = ?', [mb_strtolower($code)])
            ->first();
    }

    private function userCanManageBranch(ImportContext $context, int $branchId): bool
    {
        $user = User::query()
            ->where('organization_id', $context->organizationId)
            ->where('status', UserStatus::Active->value)
            ->find($context->userId);

        if (! $user instanceof User) {
            return false;
        }

        return $this->permissions->can($user, 'academic.class.create', $branchId)
            && $this->permissions->can($user, 'academic.section.create', $branchId);
    }

    /**
     * @return array{session: AcademicSession|null, error: string|null}
     */
    private function resolveSession(int $institutionId, string $name, EducationLevel $level): array
    {
        $candidates = AcademicSession::query()
            ->where('institution_id', $institutionId)
            ->where('name', $name)
            ->whereIn('status', [SessionStatus::Planning->value, SessionStatus::Active->value])
            ->get()
            ->filter(fn (AcademicSession $s): bool => $this->compatibility->tracksCompatible($s->track, $level->track))
            ->values();

        if ($candidates->isEmpty()) {
            return [
                'session' => null,
                'error' => 'academic::screens.imports.classes_and_sections.errors.session_not_found',
            ];
        }

        if ($candidates->count() > 1) {
            return [
                'session' => null,
                'error' => 'academic::screens.imports.classes_and_sections.errors.session_ambiguous',
            ];
        }

        /** @var AcademicSession $only */
        $only = $candidates->first();

        return ['session' => $only, 'error' => null];
    }

    private function resolveShift(Branch $branch, string $name): ?Shift
    {
        return Shift::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $branch->organization_id)
            ->where('branch_id', $branch->id)
            ->whereNull('deleted_at')
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();
    }

    private function resolveRoom(Branch $branch, string $code): ?Room
    {
        return Room::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $branch->organization_id)
            ->where('branch_id', $branch->id)
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->whereRaw('LOWER(code) = ?', [mb_strtolower($code)])
            ->first();
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function normalized(array $row, ?Branch $branch): array
    {
        return [
            'branch_code' => $branch !== null ? $branch->code : $this->cleanString($row['branch_code'] ?? null),
            'session_name' => $this->cleanString($row['session_name'] ?? null),
            'level_code' => strtoupper($this->cleanString($row['level_code'] ?? null) ?? ''),
            'group_code' => strtoupper($this->cleanString($row['group_code'] ?? null) ?? ''),
            'class_name' => $this->cleanString($row['class_name'] ?? null),
            'section_name' => $this->cleanString($row['section_name'] ?? null),
            'capacity' => $row['capacity'] ?? null,
            'shift_name' => $this->cleanString($row['shift_name'] ?? null),
            'wing' => $this->cleanString($row['wing'] ?? null),
            'room_code' => $this->cleanString($row['room_code'] ?? null),
        ];
    }

    private function cleanString(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
