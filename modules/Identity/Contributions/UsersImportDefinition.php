<?php

declare(strict_types=1);

namespace Modules\Identity\Contributions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Route;
use Modules\Core\Contracts\ImportExport\ImportDefinition;
use Modules\Core\Data\ImportExport\CreatedRecordRef;
use Modules\Core\Data\ImportExport\DuplicateMatch;
use Modules\Core\Data\ImportExport\ImportColumn;
use Modules\Core\Data\ImportExport\ImportContext;
use Modules\Core\Data\ImportExport\RowResult;
use Modules\Core\Enums\Portal;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Services\PhoneNumberNormalizer;
use Modules\Identity\Actions\AssignRole;
use Modules\Identity\Actions\CreateStaffUser;
use Modules\Identity\Events\UserInvited;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Identity\Services\SubsetRuleChecker;
use Modules\Organization\Models\Branch;

final class UsersImportDefinition implements ImportDefinition
{
    /** @var array<string, array{emails: array<string, true>, mobiles: array<string, true>, usernames: array<string, true>}> */
    private array $existingCache = [];

    /** @var array<int, array<string, Role>> */
    private array $roleCache = [];

    /** @var array<int, array<string, Branch>> */
    private array $branchCache = [];

    /** @var array<string, User|null> */
    private array $actorCache = [];

    /** @var array<string, string|null> */
    private array $subsetDecisionCache = [];

    public function __construct(
        private readonly PhoneNumberNormalizer $phoneNormalizer,
        private readonly SubsetRuleChecker $subsetRuleChecker,
        private readonly CreateStaffUser $createStaffUser,
        private readonly AssignRole $assignRole,
    ) {}

    public function key(): string
    {
        return 'users';
    }

    public function permission(): string
    {
        return 'identity.user.import';
    }

    public function labelKey(): string
    {
        return 'identity::screens.imports.users.label';
    }

    public function descriptionKey(): string
    {
        return 'identity::screens.imports.users.description';
    }

    public function columns(): array
    {
        return [
            new ImportColumn(
                key: 'name',
                labelEn: 'Full name',
                labelUr: 'پورا نام',
                required: true,
                type: 'string',
                sample: 'Ayesha Khan',
                helpEn: 'Staff member full name in English.',
                helpUr: 'عملے کے رکن کا پورا نام انگریزی میں۔',
                aliases: ['name', 'full name', 'staff name', 'نام'],
            ),
            new ImportColumn(
                key: 'name_ur',
                labelEn: 'Urdu name',
                labelUr: 'اردو نام',
                required: false,
                type: 'string',
                sample: 'عائشہ خان',
                helpEn: 'Optional name in Urdu script.',
                helpUr: 'اختیاری نام اردو میں۔',
                aliases: ['name_ur', 'name ur', 'urdu name', 'اردو نام'],
            ),
            new ImportColumn(
                key: 'mobile',
                labelEn: 'Mobile',
                labelUr: 'موبائل نمبر',
                required: false,
                type: 'phone',
                sample: '03001234567',
                helpEn: 'Pakistan or E.164 phone number.',
                helpUr: 'پاکستانی یا E.164 موبائل نمبر۔',
                aliases: ['mobile', 'phone', 'mobile_e164', 'contact', 'موبائل', 'فون'],
            ),
            new ImportColumn(
                key: 'email',
                labelEn: 'Email',
                labelUr: 'ای میل',
                required: false,
                type: 'email',
                sample: 'ayesha@school.example',
                helpEn: 'At least one of email, mobile, or username is required.',
                helpUr: 'ای میل، موبائل یا صارف نام میں سے کم از کم ایک لازمی ہے۔',
                aliases: ['email', 'email address', 'ای میل'],
            ),
            new ImportColumn(
                key: 'username',
                labelEn: 'Username',
                labelUr: 'صارف نام',
                required: false,
                type: 'string',
                sample: 'ayesha.khan',
                helpEn: 'Unique login username (letters, digits, dot, underscore, hyphen).',
                helpUr: 'منفرد لاگ ان صارف نام۔',
                aliases: ['username', 'user name', 'login', 'صارف نام'],
            ),
            new ImportColumn(
                key: 'role_slug',
                labelEn: 'Initial role slug',
                labelUr: 'ابتدائی کردار کوڈ',
                required: false,
                type: 'enum',
                allowedValues: $this->availableRoleSlugs(),
                sample: 'subject_teacher',
                helpEn: 'Role slug assigned on creation (subject to your own role permissions).',
                helpUr: 'ابتدائی کردار کا کوڈ (آپ کے اپنے اختیارات کی حد کے اندر)۔',
                aliases: ['role', 'role_slug', 'initial role slug', 'initial_role_slug', 'کردار'],
            ),
            new ImportColumn(
                key: 'branch_code',
                labelEn: 'Branch code',
                labelUr: 'شاخ کوڈ',
                required: false,
                type: 'string',
                sample: 'MAIN',
                helpEn: 'Branch code for preferred branch and branch-scoped role assignment.',
                helpUr: 'ترجیحی شاخ اور شاخ کی سطح کی کردار تقرری کے لیے کوڈ۔',
                aliases: ['branch', 'branch_code', 'branch code', 'شاخ', 'شاخ کوڈ'],
            ),
        ];
    }

    public function uniquenessKeys(): array
    {
        return [
            ['email'],
            ['mobile'],
            ['username'],
        ];
    }

    public function supportsUpdateMode(): bool
    {
        return false;
    }

    public function validateRow(array $row, ImportContext $context): RowResult
    {
        $errors = [];
        $warnings = [];
        $displayData = [];
        $locale = $context->locale === 'ur' ? 'ur' : 'en';

        $name = $this->cleanString($row['name'] ?? null);
        $nameUr = $this->cleanString($row['name_ur'] ?? null);
        $email = $this->cleanString($row['email'] ?? null);
        $email = $email !== null ? mb_strtolower($email) : null;
        $rawMobile = $this->cleanString($row['mobile'] ?? null);
        $username = $this->cleanString($row['username'] ?? null);
        $roleSlug = $this->cleanString($row['role_slug'] ?? null);
        $branchCode = $this->cleanString($row['branch_code'] ?? null);

        $mobileE164 = null;
        if ($rawMobile !== null) {
            try {
                $mobileE164 = $this->phoneNormalizer->toE164($rawMobile);
            } catch (DomainRuleViolation) {
                $errors[] = [
                    'column' => 'mobile',
                    'message' => __('identity::screens.imports.users.errors.invalid_mobile', [], $locale),
                ];
            }
        }

        if ($email === null && $mobileE164 === null && $username === null) {
            $errors[] = [
                'column' => 'email',
                'message' => __('identity::screens.imports.users.errors.identifier_required', [], $locale),
            ];
        }

        if ($username !== null && preg_match('/^[A-Za-z0-9._-]{3,60}$/', $username) !== 1) {
            $errors[] = [
                'column' => 'username',
                'message' => __('identity::screens.imports.users.errors.invalid_username', [], $locale),
            ];
        }

        $branch = null;
        if ($branchCode !== null) {
            $branch = $this->resolveBranch($context->organizationId, $branchCode);
            if (! $branch instanceof Branch) {
                $errors[] = [
                    'column' => 'branch_code',
                    'message' => __('identity::screens.imports.users.errors.invalid_branch', ['code' => $branchCode], $locale),
                ];
            } else {
                $displayData['branch_code'] = $this->branchDisplayName($branch, $locale);
            }
        }

        $role = null;
        if ($roleSlug !== null) {
            $role = $this->resolveRole($context->organizationId, $roleSlug);
            if (! $role instanceof Role) {
                $errors[] = [
                    'column' => 'role_slug',
                    'message' => __('identity::screens.imports.users.errors.invalid_role', ['slug' => $roleSlug], $locale),
                ];
            } else {
                $roleLabel = $this->roleDisplayName($role, $locale);
                $displayData['role_slug'] = $roleLabel;

                $actor = $this->resolveActor($context->organizationId, $context->userId);
                if ($actor instanceof User) {
                    $scopeType = $branch instanceof Branch ? ScopeType::Branch : ScopeType::Organization;
                    $scopeId = $branch instanceof Branch ? (int) $branch->id : null;
                    $subsetError = $this->checkSubsetCached($context->importJobId, $actor, $role, $scopeType, $scopeId, $locale);

                    if ($subsetError !== null) {
                        $errors[] = [
                            'column' => 'role_slug',
                            'message' => __('identity::screens.imports.users.errors.subset_denied', [
                                'role' => $roleLabel,
                                'reason' => $subsetError,
                            ], $locale),
                        ];
                    }
                }
            }
        } else {
            $warnings[] = [
                'column' => 'role_slug',
                'message' => __('identity::screens.imports.users.warnings.no_role', [], $locale),
            ];
        }

        if ($email === null) {
            $warnings[] = [
                'column' => 'email',
                'message' => __('identity::screens.imports.users.warnings.no_email_invite', [], $locale),
            ];
        }

        return new RowResult(
            errors: $errors,
            warnings: $warnings,
            normalizedData: [
                'name' => $name,
                'name_ur' => $nameUr,
                'mobile' => $mobileE164 ?? $rawMobile,
                'email' => $email,
                'username' => $username,
                'role_slug' => $roleSlug,
                'branch_code' => $branchCode,
            ],
            displayData: $displayData,
        );
    }

    public function findDuplicate(array $row, ImportContext $context): ?DuplicateMatch
    {
        $cache = $this->loadExistingIdentifiers($context->organizationId, $context->importJobId);
        $locale = $context->locale === 'ur' ? 'ur' : 'en';

        $email = $this->cleanString($row['email'] ?? null);
        if ($email !== null) {
            $key = mb_strtolower($email);
            if ($this->identifierExists($cache, 'emails', 'email', $key, $context->organizationId)) {
                return new DuplicateMatch(
                    scope: 'database',
                    key: 'email',
                    value: $key,
                    message: __('identity::screens.imports.users.errors.duplicate_email', ['value' => $email], $locale),
                );
            }
        }

        $mobile = $this->cleanString($row['mobile'] ?? null);
        if ($mobile !== null) {
            if ($this->identifierExists($cache, 'mobiles', 'mobile_e164', $mobile, $context->organizationId)) {
                return new DuplicateMatch(
                    scope: 'database',
                    key: 'mobile',
                    value: $mobile,
                    message: __('identity::screens.imports.users.errors.duplicate_mobile', ['value' => $mobile], $locale),
                );
            }
        }

        $username = $this->cleanString($row['username'] ?? null);
        if ($username !== null) {
            $key = mb_strtolower($username);
            if ($this->identifierExists($cache, 'usernames', 'username', $key, $context->organizationId)) {
                return new DuplicateMatch(
                    scope: 'database',
                    key: 'username',
                    value: $username,
                    message: __('identity::screens.imports.users.errors.duplicate_username', ['value' => $username], $locale),
                );
            }
        }

        return null;
    }

    public function commitRow(array $row, ImportContext $context): CreatedRecordRef
    {
        $name = $this->cleanString($row['name'] ?? null) ?? '';
        $nameUr = $this->cleanString($row['name_ur'] ?? null);
        $mobile = $this->cleanString($row['mobile'] ?? null);
        $email = $this->cleanString($row['email'] ?? null);
        $username = $this->cleanString($row['username'] ?? null);
        $roleSlug = $this->cleanString($row['role_slug'] ?? null);
        $branchCode = $this->cleanString($row['branch_code'] ?? null);

        $branch = $branchCode !== null ? $this->resolveBranch($context->organizationId, $branchCode) : null;
        if ($branchCode !== null && ! $branch instanceof Branch) {
            throw new DomainRuleViolation(
                errorCode: 'identity.invalid_branch_code',
                translationKey: 'identity::screens.imports.users.errors.invalid_branch',
                context: ['code' => $branchCode],
            );
        }

        $user = $this->createStaffUser->execute(
            name: $name,
            locale: $context->locale,
            nameUr: $nameUr,
            email: $email,
            mobile: $mobile,
            username: $username,
            preferredBranchId: $branch instanceof Branch ? (int) $branch->id : $context->branchId,
            password: null,
            mustChangePassword: true,
        );

        if ($roleSlug !== null) {
            $role = $this->resolveRole($context->organizationId, $roleSlug);
            if (! $role instanceof Role) {
                throw new DomainRuleViolation(
                    errorCode: 'identity.invalid_role_slug',
                    translationKey: 'identity::screens.imports.users.errors.invalid_role',
                    context: ['slug' => $roleSlug],
                );
            }

            /** @var User $actor */
            $actor = User::query()->findOrFail($context->userId);
            $scopeType = $branch instanceof Branch ? ScopeType::Branch : ScopeType::Organization;
            $scopeId = $branch instanceof Branch ? (int) $branch->id : null;

            $this->assignRole->execute(
                actor: $actor,
                target: $user,
                role: $role,
                scopeType: $scopeType,
                scopeId: $scopeId,
                visibility: null,
                startsOn: CarbonImmutable::today(),
                endsOn: null,
                reason: "Imported via job {$context->importJobUuid}",
            );
        }

        return new CreatedRecordRef(
            type: 'user',
            id: (int) $user->id,
            uuid: $user->uuid,
        );
    }

    public function afterCommitRow(CreatedRecordRef $record, array $row, ImportContext $context): void
    {
        $loginUrl = Route::has('auth.login') ? route('auth.login') : url('/login');

        event(new UserInvited(
            organizationId: $context->organizationId,
            userId: $record->id,
            userUuid: $record->uuid ?? '',
            name: (string) ($row['name'] ?? ''),
            email: $this->cleanString($row['email'] ?? null),
            loginUrl: $loginUrl,
        ));
    }

    /**
     * @return list<string>
     */
    private function availableRoleSlugs(): array
    {
        try {
            $slugs = Role::query()
                ->where('portal', Portal::App->value)
                ->orderBy('slug')
                ->pluck('slug')
                ->unique()
                ->values()
                ->all();

            return array_values(array_map('strval', $slugs));
        } catch (\Throwable) {
            return [];
        }
    }

    private function resolveRole(int $organizationId, string $slug): ?Role
    {
        if (! isset($this->roleCache[$organizationId])) {
            $this->roleCache[$organizationId] = [];
            $roles = Role::query()
                ->where('portal', Portal::App->value)
                ->get();

            foreach ($roles as $role) {
                $this->roleCache[$organizationId][$role->slug] = $role;
            }
        }

        return $this->roleCache[$organizationId][$slug] ?? null;
    }

    private function resolveBranch(int $organizationId, string $code): ?Branch
    {
        if (! isset($this->branchCache[$organizationId])) {
            $this->branchCache[$organizationId] = [];
            $branches = Branch::query()->get();

            foreach ($branches as $branch) {
                $this->branchCache[$organizationId][mb_strtolower($branch->code)] = $branch;
            }
        }

        return $this->branchCache[$organizationId][mb_strtolower($code)] ?? null;
    }

    /**
     * @return array{emails: array<string, true>, mobiles: array<string, true>, usernames: array<string, true>}|null
     */
    private function loadExistingIdentifiers(int $organizationId, int $importJobId): ?array
    {
        $cacheKey = "{$organizationId}:{$importJobId}";
        if (isset($this->existingCache[$cacheKey])) {
            return $this->existingCache[$cacheKey];
        }

        // Keep cache bounded per request/job to prevent cross-job staleness or runaway RAM.
        $this->existingCache = [];
        $this->actorCache = [];
        $this->subsetDecisionCache = [];

        $count = User::query()->where('organization_id', $organizationId)->count();
        if ($count > 50000) {
            return null;
        }

        $emails = [];
        $mobiles = [];
        $usernames = [];

        foreach (User::query()
            ->where('organization_id', $organizationId)
            ->select(['email', 'mobile_e164', 'username'])
            ->cursor() as $existing) {
            if (is_string($existing->email) && $existing->email !== '') {
                $emails[mb_strtolower($existing->email)] = true;
            }
            if (is_string($existing->mobile_e164) && $existing->mobile_e164 !== '') {
                $mobiles[$existing->mobile_e164] = true;
            }
            if (is_string($existing->username) && $existing->username !== '') {
                $usernames[mb_strtolower($existing->username)] = true;
            }
        }

        return $this->existingCache[$cacheKey] = [
            'emails' => $emails,
            'mobiles' => $mobiles,
            'usernames' => $usernames,
        ];
    }

    /**
     * @param  array{emails: array<string, true>, mobiles: array<string, true>, usernames: array<string, true>}|null  $cache
     */
    private function identifierExists(
        ?array $cache,
        string $bucket,
        string $column,
        string $value,
        int $organizationId,
    ): bool {
        if ($cache !== null) {
            return isset($cache[$bucket][$value]);
        }

        return User::query()
            ->where('organization_id', $organizationId)
            ->where($column, $value)
            ->exists();
    }

    private function resolveActor(int $organizationId, int $userId): ?User
    {
        $key = "{$organizationId}:{$userId}";
        if (! array_key_exists($key, $this->actorCache)) {
            $found = User::query()->find($userId);
            $this->actorCache[$key] = $found instanceof User ? $found : null;
        }

        return $this->actorCache[$key];
    }

    private function checkSubsetCached(
        int $importJobId,
        User $actor,
        Role $role,
        ScopeType $scopeType,
        ?int $scopeId,
        string $locale,
    ): ?string {
        $key = "{$importJobId}:{$actor->id}:{$role->id}:{$scopeType->value}:".($scopeId ?? 'org').":{$locale}";
        if (array_key_exists($key, $this->subsetDecisionCache)) {
            return $this->subsetDecisionCache[$key];
        }

        $previousLocale = app()->getLocale();
        app()->setLocale($locale);

        try {
            $this->subsetRuleChecker->assertCanAssignRole(
                actor: $actor,
                role: $role,
                scopeType: $scopeType,
                scopeId: $scopeId,
                assignmentVisibility: null,
                startsOn: CarbonImmutable::today(),
            );

            return $this->subsetDecisionCache[$key] = null;
        } catch (DomainRuleViolation $e) {
            return $this->subsetDecisionCache[$key] = $e->getMessage();
        } finally {
            app()->setLocale($previousLocale);
        }
    }

    private function roleDisplayName(Role $role, string $locale): string
    {
        return $locale === 'ur' && is_string($role->name_ur) && $role->name_ur !== ''
            ? $role->name_ur
            : $role->name;
    }

    private function branchDisplayName(Branch $branch, string $locale): string
    {
        return $locale === 'ur' && is_string($branch->name_ur) && $branch->name_ur !== ''
            ? $branch->name_ur
            : $branch->name;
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
