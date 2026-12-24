<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Modules\Audit\Models\AuditLog;
use Modules\Core\Contracts\ImportExport\ImportDefinition;
use Modules\Core\Data\ImportExport\CreatedRecordRef;
use Modules\Core\Data\ImportExport\DuplicateMatch;
use Modules\Core\Data\ImportExport\ImportColumn;
use Modules\Core\Data\ImportExport\ImportContext;
use Modules\Core\Data\ImportExport\RowResult;
use Modules\Identity\Events\UserInvited;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\ImportExport\Actions\CommitImportJob;
use Modules\ImportExport\Actions\CreateImportJob;
use Modules\ImportExport\Actions\StartImportValidation;
use Modules\ImportExport\Enums\ImportJobRowStatus;
use Modules\ImportExport\Enums\ImportJobStatus;
use Modules\ImportExport\Events\ImportCompleted;
use Modules\ImportExport\Jobs\CommitImportChunk;
use Modules\ImportExport\Jobs\FinalizeImport;
use Modules\ImportExport\Jobs\PurgeOldImportRows;
use Modules\ImportExport\Models\ImportJob;
use Modules\ImportExport\Models\ImportJobRow;
use Modules\ImportExport\Services\ImportRegistry;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

it('imports 50 valid users with audit import_job_id, sends invitations after commit, flags bad rows, and generates an error file', function (): void {
    Storage::fake('private');
    Event::fake([UserInvited::class, ImportCompleted::class]);

    $fixture = TwoTenantFixture::create();
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);
    $branch = $fixture->tenantA['branch1'];

    $actor = inTenant($fixture->orgA, fn () => actingAsRole('org_owner', $fixture->orgA, $branch));

    inTenant($fixture->orgA, function () use ($actor, $branch, $fixture): void {
        // Pre-existing user for database duplicate check
        User::factory()->inOrganization($fixture->orgA)->create([
            'name' => 'Existing Staff',
            'mobile_e164' => '+923009990001',
            'email' => 'existing@school.test',
        ]);

        $lines = ['name,name_ur,mobile,email,username,role_slug,branch_code'];
        for ($i = 1; $i <= 50; $i++) {
            $mobile = sprintf('0301%07d', $i);
            $lines[] = "Staff {$i},استاد {$i},{$mobile},staff{$i}@school.test,staff_{$i},subject_teacher,{$branch->code}";
        }
        // In-file duplicate mobile (matches row 2)
        $lines[] = "Dup In File,,03010000001,dupfile@school.test,dup_file,subject_teacher,{$branch->code}";
        // Database duplicate mobile
        $lines[] = "Dup In Db,,03009990001,dupdb@school.test,dup_db,subject_teacher,{$branch->code}";
        // Invalid role slug
        $lines[] = "Bad Role,,03020000099,badrole@school.test,bad_role,nonexistent_role,{$branch->code}";
        // Formula injection attempt in upload
        $lines[] = "=1+1,,03020000100,formula@school.test,formula_user,subject_teacher,{$branch->code}";

        $tmp = tempnam(sys_get_temp_dir(), 'usr_imp_');
        $csvPath = $tmp.'.csv';
        rename($tmp, $csvPath);
        file_put_contents($csvPath, implode("\n", $lines));

        try {
            $upload = new UploadedFile($csvPath, 'users_batch.csv', 'text/csv', null, true);

            $job = app(CreateImportJob::class)->execute($actor, 'users', $upload, 'en');
            app(StartImportValidation::class)->execute($actor, $job, [
                'name' => 'name',
                'name_ur' => 'name_ur',
                'mobile' => 'mobile',
                'email' => 'email',
                'username' => 'username',
                'role_slug' => 'role_slug',
                'branch_code' => 'branch_code',
            ]);

            $job->refresh();
            expect($job->total_rows)->toBe(54)
                ->and($job->valid_rows)->toBe(50)
                ->and($job->error_rows)->toBe(4)
                ->and($job->status)->toBe(ImportJobStatus::Validated);

            $job = app(CommitImportJob::class)->execute($actor, $job);
            $job->refresh();

            expect($job->status)->toBe(ImportJobStatus::CompletedWithErrors)
                ->and($job->imported_rows)->toBe(50)
                ->and($job->error_rows)->toBe(4)
                ->and($job->errorFile)->not->toBeNull();

            expect(User::query()->where('username', 'like', 'staff_%')->count())->toBe(50);

            $auditCount = AuditLog::query()
                ->where('organization_id', $fixture->orgA->id)
                ->where('action', 'identity.user.created')
                ->where('new_values->import_job_id', $job->id)
                ->count();
            expect($auditCount)->toBe(50);

            Event::assertDispatchedTimes(UserInvited::class, 50);
            Event::assertDispatched(ImportCompleted::class);

            // Inspect generated error file contains errors column and all 4 error rows
            $errorBytes = Storage::disk($job->errorFile->disk)->get($job->errorFile->path);
            $errPath = tempnam(sys_get_temp_dir(), 'err_xlsx_');
            file_put_contents($errPath, (string) $errorBytes);
            try {
                $spreadsheet = IOFactory::load($errPath);
                $sheet = $spreadsheet->getSheet(0);
                $rows = $sheet->toArray();
                expect($rows)->toHaveCount(5)
                    ->and(end($rows[0]))->toBe('Errors')
                    ->and($rows[4][0])->toBe("'=1+1");
                $spreadsheet->disconnectWorksheets();
            } finally {
                @unlink($errPath);
            }
        } finally {
            @unlink($csvPath);
        }
    });
});

it('flags subset rule violations when a principal tries to import an org_owner user', function (): void {
    Storage::fake('private');

    $fixture = TwoTenantFixture::create();
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);
    $branch = $fixture->tenantA['branch1'];

    $principal = inTenant($fixture->orgA, fn () => actingAsRole('principal', $fixture->orgA, $branch));

    inTenant($fixture->orgA, function () use ($principal, $branch): void {
        $csv = "name,email,role_slug,branch_code\nShould Fail,owner2@school.test,org_owner,{$branch->code}\n";
        $tmp = tempnam(sys_get_temp_dir(), 'sub_imp_').'.csv';
        file_put_contents($tmp, $csv);

        try {
            $upload = new UploadedFile($tmp, 'subset.csv', 'text/csv', null, true);
            $job = app(CreateImportJob::class)->execute($principal, 'users', $upload);
            app(StartImportValidation::class)->execute($principal, $job, [
                'name' => 'name',
                'email' => 'email',
                'role_slug' => 'role_slug',
                'branch_code' => 'branch_code',
            ]);

            $job->refresh();
            expect($job->valid_rows)->toBe(0)
                ->and($job->error_rows)->toBe(1);

            $row = ImportJobRow::query()->where('import_job_id', $job->id)->firstOrFail();
            expect($row->status)->toBe(ImportJobRowStatus::Error);
        } finally {
            @unlink($tmp);
        }
    });
});

it('isolates chunk failures so an exception in one chunk rolls back only that chunk while others commit', function (): void {
    Storage::fake('private');
    Event::fake([ImportCompleted::class]);

    $fixture = TwoTenantFixture::create();
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);
    $actor = inTenant($fixture->orgA, fn () => actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']));

    inTenant($fixture->orgA, function () use ($actor): void {
        $registry = app(ImportRegistry::class);
        $createdKeys = [];

        $registry->register(new class($createdKeys) implements ImportDefinition
        {
            /** @param list<string> $createdKeys */
            public function __construct(private array &$createdKeys) {}

            public function key(): string
            {
                return 'chunk_test';
            }

            public function permission(): string
            {
                return 'identity.user.import';
            }

            public function labelKey(): string
            {
                return 'identity::screens.imports.users.label';
            }

            public function descriptionKey(): ?string
            {
                return null;
            }

            public function columns(): array
            {
                return [new ImportColumn('label', 'Label', 'لیبل', required: true)];
            }

            public function uniquenessKeys(): array
            {
                return [];
            }

            public function supportsUpdateMode(): bool
            {
                return false;
            }

            public function validateRow(array $row, ImportContext $context): RowResult
            {
                return new RowResult(normalizedData: $row);
            }

            public function findDuplicate(array $row, ImportContext $context): ?DuplicateMatch
            {
                return null;
            }

            public function commitRow(array $row, ImportContext $context): CreatedRecordRef
            {
                if (($row['label'] ?? '') === 'BOOM') {
                    throw new RuntimeException('Simulated chunk explosion');
                }

                $this->createdKeys[] = (string) ($row['label'] ?? '');

                return new CreatedRecordRef('dummy', count($this->createdKeys));
            }

            public function afterCommitRow(CreatedRecordRef $record, array $row, ImportContext $context): void {}
        });

        $job = ImportJob::factory()->create([
            'import_type' => 'chunk_test',
            'user_id' => $actor->id,
            'status' => ImportJobStatus::Importing,
            'total_rows' => 4,
            'valid_rows' => 4,
        ]);

        $r1 = ImportJobRow::factory()->create(['import_job_id' => $job->id, 'row_number' => 2, 'data' => ['mapped' => ['label' => 'OK-1']]]);
        $r2 = ImportJobRow::factory()->create(['import_job_id' => $job->id, 'row_number' => 3, 'data' => ['mapped' => ['label' => 'BOOM']]]);
        $r3 = ImportJobRow::factory()->create(['import_job_id' => $job->id, 'row_number' => 4, 'data' => ['mapped' => ['label' => 'OK-2']]]);
        $r4 = ImportJobRow::factory()->create(['import_job_id' => $job->id, 'row_number' => 5, 'data' => ['mapped' => ['label' => 'OK-3']]]);

        // Chunk 1 fails on row 3 -> both r1 and r2 marked Error
        CommitImportChunk::dispatchSync((int) $job->id, [(int) $r1->id, (int) $r2->id]);
        // Chunk 2 succeeds cleanly -> both r3 and r4 Imported
        CommitImportChunk::dispatchSync((int) $job->id, [(int) $r3->id, (int) $r4->id]);
        FinalizeImport::dispatchSync((int) $job->id);

        $job->refresh();
        expect($job->status)->toBe(ImportJobStatus::CompletedWithErrors)
            ->and($job->imported_rows)->toBe(2)
            ->and($job->error_rows)->toBe(2)
            ->and($r1->fresh()?->status)->toBe(ImportJobRowStatus::Error)
            ->and($r2->fresh()?->status)->toBe(ImportJobRowStatus::Error)
            ->and($r3->fresh()?->status)->toBe(ImportJobRowStatus::Imported)
            ->and($r4->fresh()?->status)->toBe(ImportJobRowStatus::Imported);
    });
});

it('purges import_job_rows older than 90 days after completion while retaining recent jobs', function (): void {
    $fixture = TwoTenantFixture::create();
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);
    $actor = inTenant($fixture->orgA, fn () => actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']));

    inTenant($fixture->orgA, function () use ($actor, $fixture): void {
        $oldJob = ImportJob::factory()->create([
            'user_id' => $actor->id,
            'status' => ImportJobStatus::Completed,
            'finished_at' => now('UTC')->subDays(95),
        ]);
        ImportJobRow::factory()->create(['import_job_id' => $oldJob->id, 'row_number' => 2]);

        $recentJob = ImportJob::factory()->create([
            'user_id' => $actor->id,
            'status' => ImportJobStatus::Completed,
            'finished_at' => now('UTC')->subDays(10),
        ]);
        ImportJobRow::factory()->create(['import_job_id' => $recentJob->id, 'row_number' => 2]);

        PurgeOldImportRows::dispatchSync($fixture->orgA->id);

        expect(ImportJobRow::query()->where('import_job_id', $oldJob->id)->count())->toBe(0)
            ->and(ImportJobRow::query()->where('import_job_id', $recentJob->id)->count())->toBe(1);
    });
});

it('localizes Urdu preview, job status, subset errors, duplicates, and error files without English validation text or raw role slug lists', function (): void {
    Storage::fake('private');

    $fixture = TwoTenantFixture::create();
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);
    $host = $fixture->tenantA['domain']->domain;
    $branch = $fixture->tenantA['branch1'];

    inTenant($fixture->orgA, static function () use ($branch): void {
        $branch->name_ur = 'مرکزی کیمپس';
        $branch->save();
    });

    $owner = inTenant($fixture->orgA, fn () => actingAsRole('org_owner', $fixture->orgA, $branch));
    $principal = inTenant($fixture->orgA, fn () => actingAsRole('principal', $fixture->orgA, $branch));
    $owner->locale = 'ur';
    $owner->save();

    $teacherRoleLabel = inTenant($fixture->orgA, static function (): string {
        $role = Role::query()->where('slug', 'subject_teacher')->firstOrFail();

        return is_string($role->name_ur) && $role->name_ur !== '' ? $role->name_ur : $role->name;
    });

    $ownerRoleLabel = inTenant($fixture->orgA, static function (): string {
        $role = Role::query()->where('slug', 'org_owner')->firstOrFail();

        return is_string($role->name_ur) && $role->name_ur !== '' ? $role->name_ur : $role->name;
    });

    $job = inTenant($fixture->orgA, function () use ($owner, $branch): ImportJob {
        $lines = [
            'name,name_ur,mobile,email,username,role_slug,branch_code',
            "Valid Teacher,مضمون استاد,03031110001,urdu1@school.test,urdu_1,subject_teacher,{$branch->code}",
            "Dup Mobile,دہرا نمبر,03031110001,urdu2@school.test,urdu_2,subject_teacher,{$branch->code}",
            "Bad Role User,غلط کردار,03031110003,urdu3@school.test,urdu_3,invalid_role,{$branch->code}",
        ];
        $tmp = tempnam(sys_get_temp_dir(), 'ur_imp_');
        $csvPath = $tmp.'.csv';
        rename($tmp, $csvPath);
        file_put_contents($csvPath, implode("\n", $lines));

        try {
            $upload = new UploadedFile($csvPath, 'users_ur.csv', 'text/csv', null, true);
            $job = app(CreateImportJob::class)->execute($owner, 'users', $upload, 'ur');
            app(StartImportValidation::class)->execute($owner, $job, [
                'name' => 'name',
                'name_ur' => 'name_ur',
                'mobile' => 'mobile',
                'email' => 'email',
                'username' => 'username',
                'role_slug' => 'role_slug',
                'branch_code' => 'branch_code',
            ], locale: 'ur');

            $job->refresh();

            return app(CommitImportJob::class)->execute($owner, $job);
        } finally {
            @unlink($csvPath);
        }
    });

    $session = ['auth.two_factor_confirmed' => true];

    // Preview screen (SCR-IMX-002) in Urdu
    $previewHtml = $this->withSession($session)
        ->actingAs($owner)
        ->get("http://{$host}".route('app.import_export.import_jobs.preview', $job, false).'?locale=ur')
        ->assertOk()
        ->assertSee('کردار موجود نہیں: invalid_role', false)
        ->assertSee('موبائل نمبر', false)
        ->assertSee('پورا نام', false)
        ->assertSee('ابتدائی کردار کوڈ', false)
        ->assertSee($teacherRoleLabel, false)
        ->assertSee('مرکزی کیمپس', false)
        ->assertDontSee('must be one of', false)
        ->assertDontSee('Role not found', false)
        ->assertDontSee('Branch not found', false)
        ->assertDontSee('academic_coordinator', false)
        ->assertDontSee('accountant', false)
        ->assertDontSee('exam_controller', false)
        ->assertDontSee('name:', false)
        ->assertDontSee('role_slug:', false)
        ->getContent();

    expect($previewHtml)->not->toContain('Duplicate mobile inside file');

    // Job status screen (SCR-IMX-003) in Urdu
    $this->withSession($session)
        ->actingAs($owner)
        ->get("http://{$host}".route('app.import_export.import_jobs.show', $job, false).'?locale=ur')
        ->assertOk()
        ->assertSee('کردار موجود نہیں: invalid_role', false)
        ->assertSee('پورا نام', false)
        ->assertDontSee('must be one of', false)
        ->assertDontSee('academic_coordinator', false)
        ->assertDontSee('role_slug:', false);

    // Downloadable error file headers and message are localized in Urdu
    inTenant($fixture->orgA, function () use ($job): void {
        $job->refresh();
        expect($job->errorFile)->not->toBeNull();
        $errorBytes = Storage::disk($job->errorFile->disk)->get($job->errorFile->path);
        $errPath = tempnam(sys_get_temp_dir(), 'err_ur_');
        file_put_contents($errPath, (string) $errorBytes);

        try {
            $spreadsheet = IOFactory::load($errPath);
            $rows = $spreadsheet->getSheet(0)->toArray();
            $header = $rows[0];
            $allText = json_encode($rows, JSON_UNESCAPED_UNICODE);

            expect(end($header))->toBe('غلطیاں')
                ->and($header[count($header) - 2])->toBe('قطار')
                ->and($allText)->toContain('کردار موجود نہیں: invalid_role')
                ->and($allText)->toContain('موبائل نمبر')
                ->and($allText)->not->toContain('must be one of')
                ->and($allText)->not->toContain('academic_coordinator');

            $spreadsheet->disconnectWorksheets();
        } finally {
            @unlink($errPath);
        }
    });

    // Subset rule error in Urdu uses role display name, not raw org_owner slug
    inTenant($fixture->orgA, function () use ($principal, $branch, $ownerRoleLabel): void {
        $csv = "name,email,role_slug,branch_code\nShould Fail,ownerur@school.test,org_owner,{$branch->code}\n";
        $tmp = tempnam(sys_get_temp_dir(), 'sub_ur_').'.csv';
        file_put_contents($tmp, $csv);

        try {
            $upload = new UploadedFile($tmp, 'subset_ur.csv', 'text/csv', null, true);
            $subsetJob = app(CreateImportJob::class)->execute($principal, 'users', $upload, 'ur');
            app(StartImportValidation::class)->execute($principal, $subsetJob, [
                'name' => 'name',
                'email' => 'email',
                'role_slug' => 'role_slug',
                'branch_code' => 'branch_code',
            ], locale: 'ur');

            $row = ImportJobRow::query()->where('import_job_id', $subsetJob->id)->firstOrFail();
            $message = (string) ($row->messages['errors'][0]['message'] ?? '');

            expect($message)->toContain('تفویض نہیں کیا جا سکتا')
                ->and($message)->toContain($ownerRoleLabel)
                ->and($message)->not->toContain('Principals cannot assign')
                ->and($message)->not->toContain('Cannot assign role')
                ->and($message)->not->toContain('org_owner');
        } finally {
            @unlink($tmp);
        }
    });
});
