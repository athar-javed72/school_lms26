<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Modules\Audit\Models\AuditLog;
use Modules\Core\Contracts\EntitlementChecker;
use Modules\Core\Contracts\ImportExport\ExportDefinition;
use Modules\Core\Data\ImportExport\ExportColumn;
use Modules\Core\Data\ImportExport\ExportContext;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Identity\Enums\PermissionOverrideEffect;
use Modules\Identity\Models\Permission;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserPermissionOverride;
use Modules\Identity\Services\PermissionCache;
use Modules\ImportExport\Actions\QueueExportJob;
use Modules\ImportExport\Enums\ExportFormat;
use Modules\ImportExport\Enums\ExportJobStatus;
use Modules\ImportExport\Events\ExportReady;
use Modules\ImportExport\Jobs\PurgeExpiredExports;
use Modules\ImportExport\Models\ExportJob;
use Modules\ImportExport\Services\ExportRegistry;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

it('exports audit logs masked and formula-safe in xlsx and csv, respects filters, and denies other users from downloading', function (): void {
    Storage::fake('private');
    Event::fake([ExportReady::class]);

    $fixture = TwoTenantFixture::create();
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);
    $host = $fixture->tenantA['domain']->domain;

    $owner = inTenant($fixture->orgA, fn () => actingAsRole('org_owner', $fixture->orgA, $fixture->tenantA['branch1']));
    $otherAdmin = inTenant($fixture->orgA, fn () => actingAsRole('org_admin', $fixture->orgA, $fixture->tenantA['branch1']));

    $exportJob = inTenant($fixture->orgA, function () use ($owner, $fixture): ExportJob {
        AuditLog::query()->create([
            'uuid' => '01JEXPORTTEST0000000000001',
            'organization_id' => $fixture->orgA->id,
            'user_id' => $owner->id,
            'action' => 'test.export.formula',
            'module' => 'settings',
            'reason' => '=SUM(1,2)',
            'old_values' => ['cnic' => '35202-1234567-1'],
            'new_values' => ['cnic' => '35202-1234567-1', 'salary' => '120000'],
            'created_at' => now('UTC'),
        ]);

        AuditLog::query()->create([
            'uuid' => '01JEXPORTTEST0000000000002',
            'organization_id' => $fixture->orgA->id,
            'user_id' => $owner->id,
            'action' => 'other.module.entry',
            'module' => 'identity',
            'reason' => 'Not matching module filter',
            'created_at' => now('UTC'),
        ]);

        return app(QueueExportJob::class)->execute(
            actor: $owner,
            exportType: 'audit_log',
            format: ExportFormat::Xlsx,
            filters: ['module' => 'settings'],
            locale: 'en',
        );
    });

    $storedFile = inTenant($fixture->orgA, function () use ($exportJob) {
        $exportJob->refresh();

        return $exportJob->storedFile;
    });

    expect($exportJob->status)->toBe(ExportJobStatus::Completed)
        ->and($exportJob->row_count)->toBe(1)
        ->and($exportJob->expires_at)->not->toBeNull()
        ->and($storedFile)->not->toBeNull();

    Event::assertDispatched(ExportReady::class);

    $bytes = Storage::disk($storedFile->disk)->get($storedFile->path);
    $path = tempnam(sys_get_temp_dir(), 'exp_');
    file_put_contents($path, (string) $bytes);

    try {
        $spreadsheet = IOFactory::load($path);
        $rows = $spreadsheet->getSheet(0)->toArray();
        expect($rows)->toHaveCount(2);

        $dataRow = $rows[1];
        // Column 6 = reason, 9 = old_values, 10 = new_values
        expect($dataRow[6])->toBe("'=SUM(1,2)")
            ->and((string) $dataRow[9])->toContain('***')
            ->and((string) $dataRow[9])->not->toContain('35202-1234567-1')
            ->and((string) $dataRow[10])->not->toContain('120000');

        $spreadsheet->disconnectWorksheets();
    } finally {
        @unlink($path);
    }

    // Another user in the same tenant cannot download this export
    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($otherAdmin)
        ->get("http://{$host}".route('app.import_export.export_jobs.download', $exportJob, false))
        ->assertForbidden();

    // Requesting user gets redirect to a user-bound signed URL
    $downloadResp = $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($owner)
        ->get("http://{$host}".route('app.import_export.export_jobs.download', $exportJob, false))
        ->assertRedirect();

    $signedUrl = $downloadResp->headers->get('Location');
    expect($signedUrl)->toBeString()->toContain("uid={$owner->id}");

    // Another user attempting to replay the signed URL is rejected (403)
    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($otherAdmin)
        ->get((string) $signedUrl)
        ->assertForbidden();

    // Owner can download cleanly via the signed URL
    $this->withSession(['auth.two_factor_confirmed' => true])
        ->actingAs($owner)
        ->get((string) $signedUrl)
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    // Expire and purge
    inTenant($fixture->orgA, function () use ($exportJob, $fixture): void {
        $exportJob->expires_at = now('UTC')->subMinute()->toImmutable();
        $exportJob->save();
        $oldPath = $exportJob->storedFile->path;
        $oldDisk = $exportJob->storedFile->disk;

        PurgeExpiredExports::dispatchSync($fixture->orgA->id);

        $exportJob->refresh();
        expect($exportJob->status)->toBe(ExportJobStatus::Expired)
            ->and($exportJob->stored_file_id)->toBeNull()
            ->and(Storage::disk($oldDisk)->exists($oldPath))->toBeFalse();
    });
});

it('masks CNIC-like columns for users without core.pii.view_full and reveals them for holders', function (): void {
    Storage::fake('private');

    $fixture = TwoTenantFixture::create();
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);

    $userWithoutPii = inTenant($fixture->orgA, fn () => actingAsRole('it_admin', $fixture->orgA, $fixture->tenantA['branch1']));

    inTenant($fixture->orgA, function () use ($userWithoutPii): void {
        $registry = app(ExportRegistry::class);
        $registry->register(new class implements ExportDefinition
        {
            public function key(): string
            {
                return 'cnic_probe';
            }

            public function permission(): string
            {
                return 'audit.log.export';
            }

            public function labelKey(): string
            {
                return 'audit::screens.export.label';
            }

            public function columns(): array
            {
                return [
                    new ExportColumn('name', 'Name', 'نام'),
                    new ExportColumn('cnic', 'CNIC', 'شناختی کارڈ', maskType: 'cnic', fullViewPermission: 'core.pii.view_full'),
                ];
            }

            public function formats(): array
            {
                return ['csv'];
            }

            public function normalizeFilters(array $rawFilters, ExportContext $context): array
            {
                return [];
            }

            public function query(array $filters, ExportContext $context): Builder
            {
                return User::query()->whereKey($context->user->getAuthIdentifier());
            }

            public function mapRow(Model $record, ExportContext $context): array
            {
                return [
                    'name' => '=Test',
                    'cnic' => '3520212345671',
                ];
            }
        });

        $job = app(QueueExportJob::class)->execute($userWithoutPii, 'cnic_probe', ExportFormat::Csv);
        $job->refresh();

        $csv = (string) Storage::disk($job->storedFile->disk)->get($job->storedFile->path);
        expect($csv)->toContain("'=Test")
            ->and($csv)->toContain('35202-•••••••-1')
            ->and($csv)->not->toContain('3520212345671');
    });
});

it('re-checks export permission and module entitlement at download time and on signed URL replay', function (): void {
    Storage::fake('private');

    $fixture = TwoTenantFixture::create();
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);
    $host = $fixture->tenantA['domain']->domain;
    $branch = $fixture->tenantA['branch1'];

    $user = inTenant($fixture->orgA, fn () => actingAsRole('it_admin', $fixture->orgA, $branch));
    $owner = inTenant($fixture->orgA, fn () => actingAsRole('org_owner', $fixture->orgA, $branch));

    $exportJob = inTenant($fixture->orgA, function () use ($user): ExportJob {
        return app(QueueExportJob::class)->execute(
            actor: $user,
            exportType: 'audit_log',
            format: ExportFormat::Csv,
            filters: [],
            locale: 'en',
        );
    });

    $session = ['auth.two_factor_confirmed' => true];

    // Before revocation: download works and produces a signed URL
    $initial = $this->withSession($session)
        ->actingAs($user)
        ->get("http://{$host}".route('app.import_export.export_jobs.download', $exportJob, false))
        ->assertRedirect();

    $signedUrl = (string) $initial->headers->get('Location');
    $this->withSession($session)->actingAs($user)->get($signedUrl)->assertOk();

    // Revoke audit.log.export via explicit deny override
    $denyOverride = inTenant($fixture->orgA, function () use ($user, $owner): UserPermissionOverride {
        $permission = Permission::query()->where('key', 'audit.log.export')->firstOrFail();
        $override = UserPermissionOverride::query()->create([
            'user_id' => $user->id,
            'permission_id' => $permission->id,
            'effect' => PermissionOverrideEffect::Deny,
            'scope_type' => ScopeType::Organization,
            'scope_id' => null,
            'visibility' => VisibilityLevel::Organization,
            'reason' => 'Revoke export permission after queuing',
            'granted_by' => $owner->id,
        ]);
        app(PermissionCache::class)->bumpUserVersion((int) $user->id);

        return $override;
    });

    // Download endpoint and previously issued signed URL both deny with 403
    $this->withSession($session)
        ->actingAs($user)
        ->get("http://{$host}".route('app.import_export.export_jobs.download', $exportJob, false))
        ->assertForbidden();

    $this->withSession($session)
        ->actingAs($user)
        ->get($signedUrl)
        ->assertForbidden();

    // Recent drawer endpoint no longer marks the job downloadable
    $recent = $this->withSession($session)
        ->actingAs($user)
        ->getJson("http://{$host}".route('app.import_export.export_jobs.recent', [], false))
        ->assertOk()
        ->json('items');

    expect($recent[0]['downloadable'])->toBeFalse()
        ->and($recent[0]['download_url'])->toBeNull();

    // Restore permission and instead disable the audit module entitlement
    inTenant($fixture->orgA, function () use ($denyOverride, $user): void {
        $denyOverride->delete();
        app(PermissionCache::class)->bumpUserVersion((int) $user->id);
    });

    $this->app->instance(EntitlementChecker::class, new class implements EntitlementChecker
    {
        public function isEnabled(int $organizationId, string $moduleKey): bool
        {
            return $moduleKey !== 'audit';
        }

        public function enabledModules(int $organizationId): array
        {
            return ['core', 'import_export'];
        }
    });

    $this->withSession($session)
        ->actingAs($user)
        ->get("http://{$host}".route('app.import_export.export_jobs.download', $exportJob, false))
        ->assertForbidden();

    $this->withSession($session)
        ->actingAs($user)
        ->get($signedUrl)
        ->assertForbidden();
});
