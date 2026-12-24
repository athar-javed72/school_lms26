<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\ImportExport\Actions\CreateImportJob;
use Modules\ImportExport\Actions\StartImportValidation;
use Modules\ImportExport\Enums\ImportJobStatus;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

it('validates a 5,000-row users import preview in under 2 minutes', function (): void {
    Storage::fake('private');

    $fixture = TwoTenantFixture::create();
    ActsAsRole::ensureTenantRbacReady($fixture->orgA);
    $branch = $fixture->tenantA['branch1'];
    $actor = inTenant($fixture->orgA, fn () => actingAsRole('org_owner', $fixture->orgA, $branch));

    inTenant($fixture->orgA, function () use ($actor, $branch): void {
        $tmp = tempnam(sys_get_temp_dir(), 'perf_5k_').'.csv';
        $handle = fopen($tmp, 'wb');
        fwrite($handle, "name,name_ur,mobile,email,username,role_slug,branch_code\n");
        for ($i = 1; $i <= 5000; $i++) {
            $mobile = sprintf('0305%07d', $i);
            fwrite($handle, "Perf User {$i},استاد {$i},{$mobile},perf{$i}@school.test,perf_{$i},subject_teacher,{$branch->code}\n");
        }
        fclose($handle);

        try {
            $start = hrtime(true);

            $upload = new UploadedFile($tmp, 'users_5000.csv', 'text/csv', null, true);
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

            $elapsedSeconds = (hrtime(true) - $start) / 1e9;
            $job->refresh();

            fwrite(STDOUT, sprintf("\n[P02.3] 5,000-row validation preview finished in %.2f s\n", $elapsedSeconds));

            expect($job->status)->toBe(ImportJobStatus::Validated)
                ->and($job->total_rows)->toBe(5000)
                ->and($job->valid_rows)->toBe(5000)
                ->and($job->error_rows)->toBe(0)
                ->and($elapsedSeconds)->toBeLessThan(120.0);
        } finally {
            @unlink($tmp);
        }
    });
})->group('performance');
