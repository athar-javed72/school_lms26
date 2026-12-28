<?php

declare(strict_types=1);

/**
 * CI-only P02.4 Gotenberg verification script (DEC-326).
 *
 * Issues test_certificate PDFs in en, ur, and bilingual modes, renders 150 DPI PNGs
 * directly from the PDFs via pdftoppm (preserving Gotenberg's running footer),
 * exercises reissue and revoke, and benchmarks a 1,000-document batch using
 * cached DocumentRenderContext, per-chunk DB eager loading (1 query per chunk),
 * and 2 parallel chunk workers x concurrency 2 (effective concurrency 4).
 *
 * Usage: php tools/ci-verify-p024.php <outDir>
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Tenancy\Tenancy;
use Modules\Document\Actions\IssueDocument;
use Modules\Document\Actions\ReissueDocument;
use Modules\Document\Actions\RenderDocumentBatch;
use Modules\Document\Actions\RevokeDocument;
use Modules\Document\Adapters\Pdf\GotenbergPdfRenderer;
use Modules\Document\Contracts\PdfRenderer;
use Modules\Document\Data\DocumentRenderContext;
use Modules\Document\Enums\DocumentLocaleMode;
use Modules\Document\Models\IssuedDocument;
use Modules\Document\Services\DocumentComposer;
use Modules\Document\Services\DocumentPdfStorage;
use Modules\Identity\Actions\SeedRoleTemplatesForOrganization;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserRoleAssignment;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Institution;
use Modules\Organization\Models\Organization;
use Symfony\Component\Process\Process;
use Tests\Fixtures\Document\TestCertificateDataProvider;
use Tests\Support\RegistersTestDocumentType;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment(['local', 'staging', 'testing'])) {
    fwrite(STDERR, "ci-verify-p024.php is allowed only in local, staging, or testing.\n");
    exit(1);
}

$outDir = $argv[1] ?? storage_path('app/tmp/p024-ci');
if (! is_dir($outDir) && ! mkdir($outDir, 0755, true) && ! is_dir($outDir)) {
    fwrite(STDERR, "Failed to create output directory {$outDir}.\n");
    exit(1);
}

RegistersTestDocumentType::register();

/** @var GotenbergPdfRenderer $renderer */
$renderer = $app->make(GotenbergPdfRenderer::class);
$app->instance(PdfRenderer::class, $renderer);

$slug = 'p024-ci-'.bin2hex(random_bytes(3));
$org = Organization::query()->create([
    'slug' => $slug,
    'legal_name' => 'Al-Falah Model High School',
    'display_name' => 'Al-Falah Model High School',
    'display_name_ur' => 'الفلاح ماڈل ہائی سکول',
    'status' => 'active',
    'timezone' => 'Asia/Karachi',
    'currency' => 'PKR',
    'default_locale' => 'en',
    'fiscal_year_start_month' => 7,
    'address' => 'Main Boulevard Campus, Gulberg III, Lahore',
    'phone' => '042-35761204',
]);

Tenancy::actAs($org->id);

$institution = Institution::query()->create([
    'name' => 'Al-Falah Model High School',
    'name_ur' => 'الفلاح ماڈل ہائی سکول',
    'type' => 'school',
    'curriculum' => 'national',
    'address' => 'Main Boulevard Campus, Gulberg III, Lahore',
    'phone' => '042-35761204',
    'is_active' => true,
]);

$branch = Branch::query()->create([
    'institution_id' => $institution->id,
    'code' => 'MAIN',
    'name' => 'Main Campus',
    'address' => 'Main Boulevard Campus, Gulberg III, Lahore',
    'phone' => '042-35761204',
    'status' => 'active',
]);

Tenancy::current()->activeBranchId = $branch->id;
Tenancy::current()->allowedBranchIds = [$branch->id];
Tenancy::current()->institutionIds = [$institution->id];
Tenancy::current()->organizationUuid = $org->uuid;

$app->make(SeedRoleTemplatesForOrganization::class)->execute($org);
Artisan::call('identity:sync-permissions');
Tenancy::actAs($org, $branch);
Tenancy::current()->activeBranchId = $branch->id;
Tenancy::current()->allowedBranchIds = [$branch->id];
Tenancy::current()->institutionIds = [$institution->id];
Tenancy::current()->organizationUuid = $org->uuid;

$principal = User::factory()->inOrganization($org)->create(['name' => 'Principal CI']);
$principalRole = Role::query()->where('slug', 'principal')->firstOrFail();
UserRoleAssignment::query()->create([
    'user_id' => $principal->id,
    'role_id' => $principalRole->id,
    'scope_type' => ScopeType::Branch,
    'scope_id' => $branch->id,
    'visibility' => null,
    'starts_on' => now()->toDateString(),
    'ends_on' => null,
    'assigned_by' => $principal->id,
    'reason' => 'P02.4 CI verification seed',
    'created_by' => $principal->id,
    'updated_by' => $principal->id,
]);
Tenancy::current()->userId = $principal->id;
$student = User::factory()->inOrganization($org)->create(['name' => 'Ayesha Khan']);

$issueAction = $app->make(IssueDocument::class);
$storage = $app->make(DocumentPdfStorage::class);

$summary = [];
$lastIssued = null;

foreach ([DocumentLocaleMode::En, DocumentLocaleMode::Ur, DocumentLocaleMode::Bilingual] as $mode) {
    /** @var IssuedDocument $doc */
    $doc = $issueAction->execute(
        documentTypeKey: 'test_certificate',
        subject: $student,
        actor: $principal,
        branchId: $branch->id,
        institutionId: $institution->id,
        localeMode: $mode,
    );

    $pdfBytes = $storage->readBytes($doc->storedFile);
    $pdfPath = $outDir."/test-certificate-{$mode->value}.pdf";
    file_put_contents($pdfPath, $pdfBytes);

    // Rasterize the real PDF via pdftoppm so Gotenberg's running footer (Page x of y) is visible in the PNG.
    $pngPrefix = $outDir."/test-certificate-{$mode->value}";
    $pngPath = $pngPrefix.'.png';
    $pdftoppm = new Process(['pdftoppm', '-png', '-r', '150', '-singlefile', $pdfPath, $pngPrefix]);
    $pdftoppm->run();
    if (! $pdftoppm->isSuccessful() || ! is_file($pngPath)) {
        fwrite(STDERR, "pdftoppm failed for {$mode->value}: ".$pdftoppm->getErrorOutput()."\n");
        exit(1);
    }

    $pngBytes = file_get_contents($pngPath);
    $summary[] = sprintf(
        'ISSUED mode=%s serial=%s code=%s pdf_bytes=%d png_bytes=%d',
        $mode->value,
        $doc->serial_no,
        $doc->verification_code,
        strlen($pdfBytes),
        is_string($pngBytes) ? strlen($pngBytes) : 0,
    );

    $lastIssued = $doc;
}

if ($lastIssued instanceof IssuedDocument) {
    $reissued = $app->make(ReissueDocument::class)->execute(
        existing: $lastIssued,
        actor: $principal,
        reason: 'CI verification reissue check for bilingual certificate.',
    );
    $lastIssued->refresh();
    $revoked = $app->make(RevokeDocument::class)->execute(
        document: $reissued,
        actor: $principal,
        reason: 'CI verification revoke check for reissued certificate.',
    );
    $summary[] = sprintf(
        'LIFECYCLE old_status=%s old_reprint_count=%d new_serial=%s new_status=%s',
        $lastIssued->status->value,
        $lastIssued->reprint_count,
        $revoked->serial_no,
        $revoked->status->value,
    );
}

// Seed 1,000 real student user rows before starting the batch timer so chunk jobs eager-load 50 rows in 1 query.
$count = 1000;
$chunkSize = 50;
$workers = extension_loaded('pcntl') ? 2 : 1;
$concurrencyPerWorker = $workers === 2 ? 2 : 4;
$effectiveConcurrency = $workers * $concurrencyPerWorker;
$hashedPassword = Hash::make('BenchPassword123!');
$nowStr = now('UTC')->toDateTimeString();

$batchRows = [];
for ($i = 1; $i <= $count; $i++) {
    $batchRows[] = [
        'uuid' => (string) Str::ulid(),
        'organization_id' => $org->id,
        'name' => sprintf('Student %04d', $i),
        'name_ur' => sprintf('طالب علم %04d', $i),
        'email' => sprintf('bench.%s.%04d@darsora.test', $slug, $i),
        'mobile_e164' => sprintf('+92399%07d', $i),
        'username' => sprintf('bench_%s_%04d', str_replace('-', '_', $slug), $i),
        'password' => $hashedPassword,
        'locale' => 'ur',
        'status' => UserStatus::Active->value,
        'must_change_password' => false,
        'failed_login_count' => 0,
        'preferred_portal' => 'student',
        'created_at' => $nowStr,
        'updated_at' => $nowStr,
    ];
}

foreach (array_chunk($batchRows, 250) as $insertChunk) {
    DB::table('users')->insert($insertChunk);
}

/** @var list<int> $subjectIds */
$subjectIds = User::query()
    ->where('email', 'like', "bench.{$slug}.%@darsora.test")
    ->orderBy('id')
    ->pluck('id')
    ->map(static fn (mixed $id): int => (int) $id)
    ->all();

if (count($subjectIds) !== $count) {
    fwrite(STDERR, 'Expected 1,000 seeded users, got '.count($subjectIds)."\n");
    exit(1);
}

$chunks = array_chunk($subjectIds, $chunkSize);
$chunksDir = $outDir.'/batch-chunks';
if (! is_dir($chunksDir)) {
    mkdir($chunksDir, 0755, true);
}

// === End-to-end timed batch starts here ===
$batchStartNs = hrtime(true);

/** @var DocumentComposer $composer */
$composer = $app->make(DocumentComposer::class);
$cacheKey = RenderDocumentBatch::contextCacheKey($org->id, 999001);

DB::flushQueryLog();
DB::enableQueryLog();
$prepareStartNs = hrtime(true);
$renderContext = $composer->prepareContext(
    documentTypeKey: 'test_certificate',
    localeMode: DocumentLocaleMode::Bilingual,
    printedByName: $principal->name,
    institutionId: $institution->id,
    branchId: $branch->id,
);
Cache::put($cacheKey, $renderContext->toArray(), RenderDocumentBatch::CONTEXT_CACHE_TTL_SECONDS);
$prepareNs = hrtime(true) - $prepareStartNs;
$prepareQueries = count(DB::getQueryLog());
DB::disableQueryLog();

$workerRunner = static function (int $workerId) use (
    $chunks,
    $workers,
    $concurrencyPerWorker,
    $chunkSize,
    $chunksDir,
    $cacheKey,
    $org,
    $branch,
    $institution,
    $principal,
): array {
    Tenancy::actAs($org, $branch);
    Tenancy::current()->activeBranchId = $branch->id;
    Tenancy::current()->allowedBranchIds = [$branch->id];
    Tenancy::current()->institutionIds = [$institution->id];
    Tenancy::current()->organizationUuid = $org->uuid;
    Tenancy::current()->userId = $principal->id;

    /** @var DocumentComposer $workerComposer */
    $workerComposer = app(DocumentComposer::class);
    /** @var GotenbergPdfRenderer $workerRenderer */
    $workerRenderer = new GotenbergPdfRenderer(
        baseUrl: (string) config('pdf.gotenberg_url', 'http://127.0.0.1:3000'),
        connectTimeout: (int) config('pdf.connect_timeout', 5),
        requestTimeout: (int) config('pdf.request_timeout', 30),
        mergeTimeout: (int) config('pdf.merge_timeout', 120),
        presets: config('pdf.presets', []),
    );
    $provider = new TestCertificateDataProvider;

    $cached = Cache::get($cacheKey);
    if (! is_array($cached)) {
        throw new RuntimeException("Missing cached batch context [{$cacheKey}] in worker {$workerId}.");
    }
    $context = DocumentRenderContext::fromArray($cached);

    $provideNs = 0;
    $composeNs = 0;
    $renderNs = 0;
    $chunkMergeNs = 0;
    $chunkQueryCounts = [];
    $latenciesMs = [];
    $chunkFiles = [];
    $workerPeakBytes = 0;

    foreach ($chunks as $chunkIndex => $chunkIds) {
        if ($chunkIndex % $workers !== $workerId) {
            continue;
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $tProvide = hrtime(true);
        $dataByIdx = $provider->provideMany($chunkIds, [
            'institution_id' => $institution->id,
            'branch_id' => $branch->id,
        ]);
        $provideNs += hrtime(true) - $tProvide;
        $chunkQueryCounts[] = count(DB::getQueryLog());
        DB::disableQueryLog();

        $tCompose = hrtime(true);
        $items = [];
        $offset = $chunkIndex * $chunkSize;
        foreach ($chunkIds as $idx => $uid) {
            $seq = $offset + $idx + 1;
            $data = $dataByIdx[$idx];
            $composed = $workerComposer->composeWithContext(
                context: $context,
                data: $data,
                serialNo: sprintf('TC-MAIN-2026-%04d', $seq),
                verificationCode: sprintf('BR%010d', $seq),
                printedByName: $principal->name,
            );
            $items[] = [
                'html' => $composed->html,
                'options' => $composed->pdfOptions,
            ];
        }
        $composeNs += hrtime(true) - $tCompose;

        $tRender = hrtime(true);
        $rendered = $workerRenderer->renderManyConcurrent($items, $concurrencyPerWorker);
        $renderNs += hrtime(true) - $tRender;

        $chunkPdfs = [];
        foreach ($rendered as $r) {
            $latenciesMs[] = $r['duration_ms'];
            $chunkPdfs[] = $r['pdf'];
        }

        $tMerge = hrtime(true);
        $mergedChunk = $workerRenderer->merge($chunkPdfs);
        $chunkMergeNs += hrtime(true) - $tMerge;

        $chunkPath = sprintf('%s/chunk_%04d.pdf', $chunksDir, $chunkIndex + 1);
        file_put_contents($chunkPath, $mergedChunk);
        $chunkFiles[$chunkIndex] = $chunkPath;

        $workerPeakBytes = max($workerPeakBytes, memory_get_peak_usage(true));
        unset($items, $rendered, $chunkPdfs, $mergedChunk, $dataByIdx);
    }

    return [
        'provide_ns' => $provideNs,
        'compose_ns' => $composeNs,
        'render_ns' => $renderNs,
        'chunk_merge_ns' => $chunkMergeNs,
        'chunk_queries' => $chunkQueryCounts,
        'latencies_ms' => $latenciesMs,
        'chunk_files' => $chunkFiles,
        'peak_bytes' => $workerPeakBytes,
    ];
};

$workerStats = [];
if ($workers === 2) {
    DB::disconnect();
    $pids = [];
    for ($w = 0; $w < $workers; $w++) {
        $pid = pcntl_fork();
        if ($pid === -1) {
            fwrite(STDERR, "pcntl_fork failed for worker {$w}.\n");
            exit(1);
        }
        if ($pid === 0) {
            try {
                DB::reconnect();
                $stats = $workerRunner($w);
                file_put_contents("{$chunksDir}/worker_{$w}.json", json_encode($stats, JSON_THROW_ON_ERROR));
                exit(0);
            } catch (Throwable $e) {
                fwrite(STDERR, "Worker {$w} failed: ".$e->getMessage()."\n".$e->getTraceAsString()."\n");
                exit(1);
            }
        }
        $pids[$w] = $pid;
    }

    $failed = false;
    foreach ($pids as $w => $pid) {
        $status = 0;
        pcntl_waitpid($pid, $status);
        if (! pcntl_wifexited($status) || pcntl_wexitstatus($status) !== 0) {
            fwrite(STDERR, "Worker {$w} (pid {$pid}) exited abnormally.\n");
            $failed = true;
        }
    }
    DB::reconnect();

    if ($failed) {
        exit(1);
    }

    for ($w = 0; $w < $workers; $w++) {
        $raw = file_get_contents("{$chunksDir}/worker_{$w}.json");
        @unlink("{$chunksDir}/worker_{$w}.json");
        if (! is_string($raw)) {
            fwrite(STDERR, "Missing worker stats for worker {$w}.\n");
            exit(1);
        }
        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $workerStats[] = $decoded;
    }
} else {
    $workerStats[] = $workerRunner(0);
}

$provideSumNs = 0;
$composeSumNs = 0;
$renderSumNs = 0;
$chunkMergeSumNs = 0;
$composeMaxNs = 0;
$renderMaxNs = 0;
$chunkMergeMaxNs = 0;
$allChunkQueries = [];
$latenciesMs = [];
$chunkFiles = [];
$peakBytes = memory_get_peak_usage(true);

foreach ($workerStats as $ws) {
    $provideSumNs += (int) $ws['provide_ns'];
    $composeSumNs += (int) $ws['compose_ns'];
    $renderSumNs += (int) $ws['render_ns'];
    $chunkMergeSumNs += (int) $ws['chunk_merge_ns'];
    $composeMaxNs = max($composeMaxNs, (int) $ws['compose_ns']);
    $renderMaxNs = max($renderMaxNs, (int) $ws['render_ns']);
    $chunkMergeMaxNs = max($chunkMergeMaxNs, (int) $ws['chunk_merge_ns']);
    foreach ($ws['chunk_queries'] as $qCount) {
        $allChunkQueries[] = (int) $qCount;
    }
    foreach ($ws['latencies_ms'] as $ms) {
        $latenciesMs[] = (float) $ms;
    }
    foreach ($ws['chunk_files'] as $idx => $path) {
        $chunkFiles[(int) $idx] = (string) $path;
    }
    $peakBytes = max($peakBytes, (int) $ws['peak_bytes']);
}

ksort($chunkFiles, SORT_NUMERIC);
$chunkPayloads = [];
foreach ($chunkFiles as $cf) {
    $bytes = file_get_contents($cf);
    if (is_string($bytes)) {
        $chunkPayloads[] = $bytes;
    }
}

$finalMergeStartNs = hrtime(true);
$finalPdf = $renderer->merge($chunkPayloads);
$finalMergeNs = hrtime(true) - $finalMergeStartNs;

$finalPath = $outDir.'/test-certificate-1000-merged.pdf';
file_put_contents($finalPath, $finalPdf);
$finalBytes = strlen($finalPdf);
$peakBytes = max($peakBytes, memory_get_peak_usage(true));
Cache::forget($cacheKey);
unset($chunkPayloads, $finalPdf);

$wallSec = (hrtime(true) - $batchStartNs) / 1_000_000_000.0;

foreach ($chunkFiles as $cf) {
    @unlink($cf);
}
@rmdir($chunksDir);

sort($latenciesMs);
$p50 = $latenciesMs[(int) max(0, ceil(0.50 * count($latenciesMs)) - 1)];
$p95 = $latenciesMs[(int) max(0, ceil(0.95 * count($latenciesMs)) - 1)];
$max = $latenciesMs[count($latenciesMs) - 1];
$peakMb = $peakBytes / (1024 * 1024);
$avgChunkQueries = $allChunkQueries !== [] ? array_sum($allChunkQueries) / count($allChunkQueries) : 0.0;
$budgetVerdict = $wallSec <= 300.0 ? 'PASS' : 'FAIL';

$summary[] = sprintf(
    'BATCH count=%d chunk_size=%d chunks=%d workers=%d concurrency_per_worker=%d effective_concurrency=%d',
    $count,
    $chunkSize,
    count($chunkFiles),
    $workers,
    $concurrencyPerWorker,
    $effectiveConcurrency,
);
$summary[] = sprintf(
    'BATCH prepare_s=%.3f prepare_queries=%d chunk_queries_avg=%.2f provide_sum_s=%.3f',
    $prepareNs / 1e9,
    $prepareQueries,
    $avgChunkQueries,
    $provideSumNs / 1e9,
);
$summary[] = sprintf(
    'BATCH compose_sum_s=%.3f compose_worker_max_s=%.3f render_sum_s=%.3f render_worker_max_s=%.3f chunk_merge_sum_s=%.3f chunk_merge_worker_max_s=%.3f final_merge_s=%.3f',
    $composeSumNs / 1e9,
    $composeMaxNs / 1e9,
    $renderSumNs / 1e9,
    $renderMaxNs / 1e9,
    $chunkMergeSumNs / 1e9,
    $chunkMergeMaxNs / 1e9,
    $finalMergeNs / 1e9,
);
$summary[] = sprintf('BATCH single_p50_ms=%.2f single_p95_ms=%.2f single_max_ms=%.2f', $p50, $p95, $max);
$summary[] = sprintf(
    'BATCH wall_s=%.3f output_bytes=%d output_mb=%.2f peak_mb=%.2f budget_300s=%s',
    $wallSec,
    $finalBytes,
    $finalBytes / (1024 * 1024),
    $peakMb,
    $budgetVerdict,
);

file_put_contents($outDir.'/summary.txt', implode("\n", $summary)."\n");
echo implode("\n", $summary)."\n";
