<?php

declare(strict_types=1);

/**
 * CI-only P02.4 Gotenberg verification script (DEC-326, DEC-329, DEC-330).
 *
 * 1. Issues test_certificate PDFs in en, ur, and bilingual modes, renders 150 DPI PNGs
 *    directly from the PDFs via pdftoppm (preserving Gotenberg's running footer), and
 *    exercises reissue and revoke.
 * 2. Run A (Criterion 2 benchmark): 1,000 test_printable_slip, bilingual, institution
 *    with a PNG logo and one PNG signature image, executed end-to-end through the real
 *    RenderDocumentBatch -> RenderDocumentChunk -> MergeBatchPdf pipeline on the
 *    database queue with two forked queue:work workers on "documents" (so test types
 *    stay registered in memory).
 * 3. Run B (comparison benchmark vs 364.410 s): 1,000 bilingual QR test_certificate
 *    documents rendered through the new single-conversion-per-chunk path with page-count
 *    verification and per-document fallback.
 *
 * Usage: php tools/ci-verify-p024.php <outDir>
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Core\Enums\BulkOperationStatus;
use Modules\Core\Enums\FilePurpose;
use Modules\Core\Enums\FileScanStatus;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Models\BulkOperation;
use Modules\Core\Models\StoredFile;
use Modules\Core\Tenancy\Tenancy;
use Modules\Document\Actions\IssueDocument;
use Modules\Document\Actions\ReissueDocument;
use Modules\Document\Actions\RenderDocumentBatch;
use Modules\Document\Actions\RevokeDocument;
use Modules\Document\Adapters\Pdf\GotenbergPdfRenderer;
use Modules\Document\Contracts\PdfRenderer;
use Modules\Document\Data\ComposedDocument;
use Modules\Document\Data\DocumentRenderContext;
use Modules\Document\Enums\DocumentLocaleMode;
use Modules\Document\Enums\DocumentOrientation;
use Modules\Document\Enums\PdfPaperPreset;
use Modules\Document\Models\DocumentTemplate;
use Modules\Document\Models\IssuedDocument;
use Modules\Document\Services\DocumentComposer;
use Modules\Document\Services\DocumentPdfStorage;
use Modules\Document\Support\PdfPageCounter;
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

$createPngBytes = static function (string $kind): string {
    $img = imagecreatetruecolor(240, 80);
    if ($img === false) {
        throw new RuntimeException('GD imagecreatetruecolor failed.');
    }

    if ($kind === 'logo') {
        $bg = imagecolorallocate($img, 40, 62, 93);
        $accent = imagecolorallocate($img, 245, 198, 72);
        $white = imagecolorallocate($img, 255, 255, 255);
        imagefilledrectangle($img, 0, 0, 239, 79, $bg);
        imagefilledellipse($img, 42, 40, 52, 52, $accent);
        imagefilledrectangle($img, 84, 24, 214, 38, $white);
        imagefilledrectangle($img, 84, 48, 178, 58, $accent);
    } else {
        imagesavealpha($img, true);
        $transparent = imagecolorallocatealpha($img, 255, 255, 255, 127);
        $ink = imagecolorallocate($img, 20, 32, 58);
        imagefill($img, 0, 0, $transparent);
        imagesetthickness($img, 3);
        for ($x = 18; $x < 220; $x += 2) {
            $y1 = (int) (42 + sin($x / 12.0) * 16 + cos($x / 29.0) * 6);
            $y2 = (int) (42 + sin(($x + 2) / 12.0) * 16 + cos(($x + 2) / 29.0) * 6);
            imageline($img, $x, $y1, $x + 2, $y2, $ink);
        }
    }

    ob_start();
    imagepng($img);
    $bytes = ob_get_clean();
    imagedestroy($img);

    if (! is_string($bytes) || $bytes === '') {
        throw new RuntimeException('Failed encoding PNG image bytes.');
    }

    return $bytes;
};

$countPdfPagesWithPdfinfo = static function (string $pdfPath): int {
    $proc = new Process(['pdfinfo', $pdfPath]);
    $proc->run();
    if (! $proc->isSuccessful()) {
        return -1;
    }

    if (preg_match('/^Pages:\s+(\d+)/m', $proc->getOutput(), $matches) === 1) {
        return (int) $matches[1];
    }

    return -1;
};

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

// Seed 1,000 real student user rows before timing either benchmark.
$count = 1000;
$chunkSize = 50;
$workers = extension_loaded('pcntl') ? 2 : 1;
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

// Store a real PNG logo on the institution and a real PNG signature image for Run A.
$disk = (string) config('uploads.disk', 'private');
$storePng = static function (string $kind) use ($createPngBytes, $disk, $org, $principal): StoredFile {
    $bytes = $createPngBytes($kind);
    $ulid = (string) Str::ulid();
    $path = "org/{$org->uuid}/document/bench/{$ulid}.png";
    Storage::disk($disk)->put($path, $bytes);

    return StoredFile::query()->create([
        'uuid' => $ulid,
        'disk' => $disk,
        'path' => $path,
        'original_name' => "{$kind}.png",
        'mime_type' => 'image/png',
        'size_bytes' => strlen($bytes),
        'checksum_sha256' => hash('sha256', $bytes),
        'image_width' => 240,
        'image_height' => 80,
        'scan_status' => FileScanStatus::Skipped,
        'purpose' => FilePurpose::Photo,
        'created_by' => $principal->id,
        'updated_by' => $principal->id,
    ]);
};

$logoFile = $storePng('logo');
$signatureFile = $storePng('signature');
$institution->forceFill(['logo_file_id' => $logoFile->id])->save();

$slipTemplate = DocumentTemplate::query()->create([
    'institution_id' => $institution->id,
    'document_type' => 'test_printable_slip',
    'name' => 'Benchmark Printable Slip (Bilingual)',
    'locale_mode' => DocumentLocaleMode::Bilingual,
    'paper_size' => PdfPaperPreset::A4,
    'orientation' => DocumentOrientation::Portrait,
    'view_key' => 'doc_test::pdf.test-certificate',
    'options' => [
        'header' => [
            'show_logo' => true,
            'show_address' => true,
            'show_phone' => true,
            'use_brand_color' => false,
        ],
        'footer' => [
            'show_printed_by' => true,
            'show_printed_at' => true,
            'show_qr' => false,
        ],
        'signatures' => [
            [
                'label_en' => 'Principal',
                'label_ur' => 'پرنسپل',
                'stored_file_uuid' => $signatureFile->uuid,
            ],
        ],
        'fields_shown' => [],
    ],
    'is_default' => true,
    'version' => 1,
    'created_by' => $principal->id,
    'updated_by' => $principal->id,
]);

// =====================================================================
// RUN A: Real pipeline (RenderDocumentBatch -> RenderDocumentChunk -> MergeBatchPdf)
// on the database queue with 2 forked queue:work processes on "documents".
// Criterion 2 is judged strictly on Run A.
// =====================================================================
config([
    'queue.default' => 'database',
    'queue.connections.database.retry_after' => 360,
]);
app('queue')->setDefaultDriver('database');
DB::table('jobs')->delete();
DB::table('job_batches')->delete();

$runASubjects = [];
foreach ($subjectIds as $idx => $uid) {
    $runASubjects[] = [
        'label' => sprintf('student-%04d', $idx + 1),
        'subject' => $uid,
    ];
}

// Re-bind PdfRenderer from container factory so forked children never share curl/socket handles.
$app->forgetInstance(PdfRenderer::class);
$app->bind(PdfRenderer::class, GotenbergPdfRenderer::class);

$runAStartNs = hrtime(true);

/** @var BulkOperation $operationA */
$operationA = $app->make(RenderDocumentBatch::class)->execute(
    documentTypeKey: 'test_printable_slip',
    subjects: $runASubjects,
    actor: $principal,
    batchScope: 'bench-run-a',
    template: $slipTemplate,
    localeMode: DocumentLocaleMode::Bilingual,
    institutionId: $institution->id,
    branchId: $branch->id,
    options: [],
);

if ($workers === 2) {
    DB::disconnect();
    $pids = [];
    for ($w = 0; $w < $workers; $w++) {
        $pid = pcntl_fork();
        if ($pid === -1) {
            fwrite(STDERR, "pcntl_fork failed for Run A worker {$w}.\n");
            exit(1);
        }
        if ($pid === 0) {
            try {
                DB::reconnect();
                app()->forgetInstance(PdfRenderer::class);
                app()->bind(PdfRenderer::class, GotenbergPdfRenderer::class);
                Artisan::call('queue:work', [
                    'connection' => 'database',
                    '--queue' => 'documents',
                    '--stop-when-empty' => true,
                    '--sleep' => 0,
                    '--tries' => 2,
                    '--timeout' => 300,
                ]);
                exit(0);
            } catch (Throwable $e) {
                fwrite(STDERR, "Run A worker {$w} failed: ".$e->getMessage()."\n".$e->getTraceAsString()."\n");
                exit(1);
            }
        }
        $pids[$w] = $pid;
    }

    $workerFailed = false;
    foreach ($pids as $w => $pid) {
        $status = 0;
        pcntl_waitpid($pid, $status);
        if (! pcntl_wifexited($status) || pcntl_wexitstatus($status) !== 0) {
            fwrite(STDERR, "Run A worker {$w} (pid {$pid}) exited abnormally.\n");
            $workerFailed = true;
        }
    }
    DB::reconnect();

    if ($workerFailed) {
        exit(1);
    }
} else {
    Artisan::call('queue:work', [
        'connection' => 'database',
        '--queue' => 'documents',
        '--stop-when-empty' => true,
        '--sleep' => 0,
        '--tries' => 2,
        '--timeout' => 300,
    ]);
}

// Drain any delayed merge job (e.g. WithoutOverlapping release) if still pending.
$drainDeadline = hrtime(true) + 30_000_000_000;
while (hrtime(true) < $drainDeadline) {
    $operationA = BulkOperation::query()->findOrFail($operationA->id);
    if ($operationA->result_file_id !== null && $operationA->status !== BulkOperationStatus::Running) {
        break;
    }
    if (DB::table('jobs')->count() === 0) {
        break;
    }
    Artisan::call('queue:work', [
        'connection' => 'database',
        '--queue' => 'documents',
        '--stop-when-empty' => true,
        '--sleep' => 0,
        '--tries' => 2,
        '--timeout' => 300,
    ]);
    usleep(200_000);
}

$operationA = BulkOperation::query()->findOrFail($operationA->id);
$runAWallSec = (hrtime(true) - $runAStartNs) / 1_000_000_000.0;

if ($operationA->result_file_id === null || $operationA->resultFile === null) {
    fwrite(STDERR, "Run A finished without result_file_id (status={$operationA->status->value}).\n");
    exit(1);
}

$runAPdfBytes = $storage->readBytes($operationA->resultFile);
$runAPdfPath = $outDir.'/test-printable-slip-1000-merged.pdf';
file_put_contents($runAPdfPath, $runAPdfBytes);
$runABytes = strlen($runAPdfBytes);
$runAPages = $countPdfPagesWithPdfinfo($runAPdfPath);
unset($runAPdfBytes);

$runASummary = is_array($operationA->summary) ? $operationA->summary : [];
$runATimings = is_array($runASummary['timings'] ?? null) ? $runASummary['timings'] : [];
$runAChunks = is_array($runASummary['chunks'] ?? null) ? $runASummary['chunks'] : [];
$runAFallbackChunks = (int) ($runASummary['fallback_chunk_count'] ?? 0);
$runAComposeS = (float) ($runATimings['compose_ms'] ?? 0.0) / 1000.0;
$runARenderS = (float) ($runATimings['render_ms'] ?? 0.0) / 1000.0;
$runAChunkMergeS = (float) ($runATimings['chunk_merge_ms'] ?? 0.0) / 1000.0;
$runAFinalMergeS = (float) ($runATimings['final_merge_ms'] ?? 0.0) / 1000.0;
$runAMergeS = (float) ($runATimings['merge_ms'] ?? 0.0) / 1000.0;
$runAProvideS = (float) ($runATimings['provide_ms'] ?? 0.0) / 1000.0;
$runABudget = $runAWallSec <= 300.0 ? 'PASS' : 'FAIL';

$summary[] = sprintf(
    'RUN_A count=%d chunk_size=%d chunks=%d workers=%d type=test_printable_slip locale=bilingual logo=1 signature=1',
    $count,
    $chunkSize,
    count($runAChunks),
    $workers,
);
$summary[] = sprintf(
    'RUN_A wall_s=%.3f provide_sum_s=%.3f compose_sum_s=%.3f render_sum_s=%.3f chunk_merge_sum_s=%.3f final_merge_s=%.3f merge_total_s=%.3f',
    $runAWallSec,
    $runAProvideS,
    $runAComposeS,
    $runARenderS,
    $runAChunkMergeS,
    $runAFinalMergeS,
    $runAMergeS,
);
$summary[] = sprintf(
    'RUN_A output_bytes=%d output_mb=%.2f pages=%d fallback_chunks=%d failed_items=%d status=%s budget_300s=%s',
    $runABytes,
    $runABytes / (1024 * 1024),
    $runAPages,
    $runAFallbackChunks,
    $operationA->failed_items,
    $operationA->status->value,
    $runABudget,
);

// =====================================================================
// RUN B: Same 1,000 QR certificates as before (no logo, no signature)
// through the new single-conversion-per-chunk path with page-count
// verification and per-document fallback, for comparison with 364.410 s.
// =====================================================================
$certTemplate = DocumentTemplate::query()->create([
    'institution_id' => $institution->id,
    'document_type' => 'test_certificate',
    'name' => 'Benchmark QR Certificate (Bilingual)',
    'locale_mode' => DocumentLocaleMode::Bilingual,
    'paper_size' => PdfPaperPreset::A4,
    'orientation' => DocumentOrientation::Portrait,
    'view_key' => 'doc_test::pdf.test-certificate',
    'options' => [
        'header' => [
            'show_logo' => false,
            'show_address' => true,
            'show_phone' => true,
            'use_brand_color' => false,
        ],
        'footer' => [
            'show_printed_by' => true,
            'show_printed_at' => true,
            'show_qr' => true,
        ],
        'signatures' => [],
        'fields_shown' => [],
    ],
    'is_default' => false,
    'version' => 1,
    'created_by' => $principal->id,
    'updated_by' => $principal->id,
]);

$chunks = array_chunk($subjectIds, $chunkSize);
$chunksDir = $outDir.'/run-b-chunks';
if (! is_dir($chunksDir)) {
    mkdir($chunksDir, 0755, true);
}

$runBStartNs = hrtime(true);

/** @var DocumentComposer $composer */
$composer = $app->make(DocumentComposer::class);
$cacheKeyB = RenderDocumentBatch::contextCacheKey($org->id, 999002);

$prepareStartNs = hrtime(true);
$renderContextB = $composer->prepareContext(
    documentTypeKey: 'test_certificate',
    template: $certTemplate,
    localeMode: DocumentLocaleMode::Bilingual,
    printedByName: $principal->name,
    institutionId: $institution->id,
    branchId: $branch->id,
);
Cache::put($cacheKeyB, $renderContextB->toArray(), RenderDocumentBatch::CONTEXT_CACHE_TTL_SECONDS);
$prepareBNs = hrtime(true) - $prepareStartNs;

$runBWorker = static function (int $workerId) use (
    $chunks,
    $workers,
    $chunkSize,
    $chunksDir,
    $cacheKeyB,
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
    $workerRenderer = new GotenbergPdfRenderer(
        baseUrl: (string) config('pdf.gotenberg_url', 'http://127.0.0.1:3000'),
        connectTimeout: (int) config('pdf.connect_timeout', 5),
        requestTimeout: max(120, (int) config('pdf.request_timeout', 30)),
        mergeTimeout: (int) config('pdf.merge_timeout', 120),
        presets: config('pdf.presets', []),
    );
    $provider = new TestCertificateDataProvider;

    $cached = Cache::get($cacheKeyB);
    if (! is_array($cached)) {
        throw new RuntimeException("Missing cached Run B context [{$cacheKeyB}] in worker {$workerId}.");
    }
    $context = DocumentRenderContext::fromArray($cached);

    $provideNs = 0;
    $composeNs = 0;
    $renderNs = 0;
    $chunkMergeNs = 0;
    $fallbackChunks = 0;
    $chunkFiles = [];
    $workerPeakBytes = 0;

    foreach ($chunks as $chunkIndex => $chunkIds) {
        if ($chunkIndex % $workers !== $workerId) {
            continue;
        }

        $tProvide = hrtime(true);
        $dataByIdx = $provider->provideMany($chunkIds, [
            'institution_id' => $institution->id,
            'branch_id' => $branch->id,
        ]);
        $provideNs += hrtime(true) - $tProvide;

        $tCompose = hrtime(true);
        /** @var list<ComposedDocument> $composedList */
        $composedList = [];
        $offset = $chunkIndex * $chunkSize;
        foreach ($chunkIds as $idx => $uid) {
            $seq = $offset + $idx + 1;
            $composedList[] = $workerComposer->composeWithContext(
                context: $context,
                data: $dataByIdx[$idx],
                serialNo: sprintf('TC-MAIN-2026-%04d', $seq),
                verificationCode: sprintf('BR%010d', $seq),
                printedByName: $principal->name,
            );
        }
        $chunkPayload = $workerComposer->composeChunk($context, $composedList);
        $composeNs += hrtime(true) - $tCompose;

        $tRender = hrtime(true);
        $chunkBytes = null;
        $usedFallback = false;
        $expectedPages = count($composedList);

        try {
            $candidate = $workerRenderer->render($chunkPayload['html'], $chunkPayload['options']);
            if (PdfPageCounter::count($candidate) === $expectedPages) {
                $chunkBytes = $candidate;
            } else {
                $usedFallback = true;
            }
        } catch (Throwable) {
            $usedFallback = true;
        }

        if ($usedFallback) {
            $fallbackChunks++;
            $inputs = array_map(
                static fn (ComposedDocument $doc): array => ['html' => $doc->html, 'options' => $doc->pdfOptions],
                $composedList,
            );
            $rendered = $workerRenderer->renderManyConcurrent($inputs, 2);
            $chunkPdfs = array_column($rendered, 'pdf');
            $renderNs += hrtime(true) - $tRender;

            $tMerge = hrtime(true);
            $chunkBytes = $workerRenderer->merge($chunkPdfs);
            $chunkMergeNs += hrtime(true) - $tMerge;
            unset($rendered, $chunkPdfs);
        } else {
            $renderNs += hrtime(true) - $tRender;
        }

        $chunkPath = sprintf('%s/chunk_%04d.pdf', $chunksDir, $chunkIndex + 1);
        file_put_contents($chunkPath, $chunkBytes);
        $chunkFiles[$chunkIndex] = $chunkPath;

        $workerPeakBytes = max($workerPeakBytes, memory_get_peak_usage(true));
        unset($composedList, $chunkPayload, $chunkBytes, $dataByIdx);
    }

    return [
        'provide_ns' => $provideNs,
        'compose_ns' => $composeNs,
        'render_ns' => $renderNs,
        'chunk_merge_ns' => $chunkMergeNs,
        'fallback_chunks' => $fallbackChunks,
        'chunk_files' => $chunkFiles,
        'peak_bytes' => $workerPeakBytes,
    ];
};

$workerStatsB = [];
if ($workers === 2) {
    DB::disconnect();
    $pids = [];
    for ($w = 0; $w < $workers; $w++) {
        $pid = pcntl_fork();
        if ($pid === -1) {
            fwrite(STDERR, "pcntl_fork failed for Run B worker {$w}.\n");
            exit(1);
        }
        if ($pid === 0) {
            try {
                DB::reconnect();
                $stats = $runBWorker($w);
                file_put_contents("{$chunksDir}/worker_{$w}.json", json_encode($stats, JSON_THROW_ON_ERROR));
                exit(0);
            } catch (Throwable $e) {
                fwrite(STDERR, "Run B worker {$w} failed: ".$e->getMessage()."\n".$e->getTraceAsString()."\n");
                exit(1);
            }
        }
        $pids[$w] = $pid;
    }

    $failedB = false;
    foreach ($pids as $w => $pid) {
        $status = 0;
        pcntl_waitpid($pid, $status);
        if (! pcntl_wifexited($status) || pcntl_wexitstatus($status) !== 0) {
            fwrite(STDERR, "Run B worker {$w} (pid {$pid}) exited abnormally.\n");
            $failedB = true;
        }
    }
    DB::reconnect();

    if ($failedB) {
        exit(1);
    }

    for ($w = 0; $w < $workers; $w++) {
        $raw = file_get_contents("{$chunksDir}/worker_{$w}.json");
        @unlink("{$chunksDir}/worker_{$w}.json");
        if (! is_string($raw)) {
            fwrite(STDERR, "Missing Run B worker stats for worker {$w}.\n");
            exit(1);
        }
        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $workerStatsB[] = $decoded;
    }
} else {
    $workerStatsB[] = $runBWorker(0);
}

$provideSumBNs = 0;
$composeSumBNs = 0;
$composeMaxBNs = 0;
$renderSumBNs = 0;
$renderMaxBNs = 0;
$chunkMergeSumBNs = 0;
$fallbackChunksB = 0;
$chunkFilesB = [];
$peakBytesB = memory_get_peak_usage(true);

foreach ($workerStatsB as $ws) {
    $provideSumBNs += (int) $ws['provide_ns'];
    $composeSumBNs += (int) $ws['compose_ns'];
    $composeMaxBNs = max($composeMaxBNs, (int) $ws['compose_ns']);
    $renderSumBNs += (int) $ws['render_ns'];
    $renderMaxBNs = max($renderMaxBNs, (int) $ws['render_ns']);
    $chunkMergeSumBNs += (int) $ws['chunk_merge_ns'];
    $fallbackChunksB += (int) $ws['fallback_chunks'];
    foreach ($ws['chunk_files'] as $idx => $path) {
        $chunkFilesB[(int) $idx] = (string) $path;
    }
    $peakBytesB = max($peakBytesB, (int) $ws['peak_bytes']);
}

ksort($chunkFilesB, SORT_NUMERIC);
$chunkPayloadsB = [];
foreach ($chunkFilesB as $cf) {
    $bytes = file_get_contents($cf);
    if (is_string($bytes)) {
        $chunkPayloadsB[] = $bytes;
    }
}

$finalMergeBStartNs = hrtime(true);
$finalPdfB = $app->make(GotenbergPdfRenderer::class)->merge($chunkPayloadsB);
$finalMergeBNs = hrtime(true) - $finalMergeBStartNs;

$finalPathB = $outDir.'/test-certificate-1000-merged.pdf';
file_put_contents($finalPathB, $finalPdfB);
$finalBytesB = strlen($finalPdfB);
$runBPages = $countPdfPagesWithPdfinfo($finalPathB);
$peakBytesB = max($peakBytesB, memory_get_peak_usage(true));
Cache::forget($cacheKeyB);
unset($chunkPayloadsB, $finalPdfB);

$runBWallSec = (hrtime(true) - $runBStartNs) / 1_000_000_000.0;

foreach ($chunkFilesB as $cf) {
    @unlink($cf);
}
@rmdir($chunksDir);

$summary[] = sprintf(
    'RUN_B count=%d chunk_size=%d chunks=%d workers=%d type=test_certificate locale=bilingual qr=1',
    $count,
    $chunkSize,
    count($chunkFilesB),
    $workers,
);
$summary[] = sprintf(
    'RUN_B prepare_s=%.3f wall_s=%.3f provide_sum_s=%.3f compose_sum_s=%.3f compose_worker_max_s=%.3f render_sum_s=%.3f render_worker_max_s=%.3f chunk_merge_sum_s=%.3f final_merge_s=%.3f merge_total_s=%.3f',
    $prepareBNs / 1e9,
    $runBWallSec,
    $provideSumBNs / 1e9,
    $composeSumBNs / 1e9,
    $composeMaxBNs / 1e9,
    $renderSumBNs / 1e9,
    $renderMaxBNs / 1e9,
    $chunkMergeSumBNs / 1e9,
    $finalMergeBNs / 1e9,
    ($chunkMergeSumBNs + $finalMergeBNs) / 1e9,
);
$summary[] = sprintf(
    'RUN_B output_bytes=%d output_mb=%.2f pages=%d fallback_chunks=%d peak_mb=%.2f prev_wall_s=364.410',
    $finalBytesB,
    $finalBytesB / (1024 * 1024),
    $runBPages,
    $fallbackChunksB,
    $peakBytesB / (1024 * 1024),
);

file_put_contents($outDir.'/summary.txt', implode("\n", $summary)."\n");
echo implode("\n", $summary)."\n";
