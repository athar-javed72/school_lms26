<?php

declare(strict_types=1);

/**
 * CI-only P02.4 Gotenberg verification script (DEC-326).
 *
 * Issues test_certificate PDFs + 150 DPI PNGs in en, ur, and bilingual modes,
 * exercises reissue and revoke, and benchmarks a 1,000-document batch render + merge
 * at concurrency 4.
 *
 * Usage: php tools/ci-verify-p024.php <outDir>
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Tenancy\Tenancy;
use Modules\Document\Actions\IssueDocument;
use Modules\Document\Actions\ReissueDocument;
use Modules\Document\Actions\RevokeDocument;
use Modules\Document\Adapters\Pdf\GotenbergPdfRenderer;
use Modules\Document\Contracts\PdfRenderer;
use Modules\Document\Data\DocumentData;
use Modules\Document\Enums\DocumentLocaleMode;
use Modules\Document\Models\IssuedDocument;
use Modules\Document\Services\DocumentComposer;
use Modules\Document\Services\DocumentPdfStorage;
use Modules\Identity\Actions\SeedRoleTemplatesForOrganization;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserRoleAssignment;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Institution;
use Modules\Organization\Models\Organization;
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
$composer = $app->make(DocumentComposer::class);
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

    $composed = $composer->composeFromIssued($doc, $principal->name);
    $pngBytes = $renderer->screenshot($composed->html, $composed->pdfOptions, 150);
    $pngPath = $outDir."/test-certificate-{$mode->value}.png";
    file_put_contents($pngPath, $pngBytes);

    $summary[] = sprintf(
        'ISSUED mode=%s serial=%s code=%s pdf_bytes=%d png_bytes=%d',
        $mode->value,
        $doc->serial_no,
        $doc->verification_code,
        strlen($pdfBytes),
        strlen($pngBytes),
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

// 1,000-document batch render + merge benchmark at concurrency 4 (chunks of 50).
$count = 1000;
$chunkSize = 50;
$concurrency = 4;
$batchStart = hrtime(true);
$renderNs = 0;
$mergeNs = 0;
/** @var list<float> $latenciesMs */
$latenciesMs = [];
/** @var list<string> $chunkFiles */
$chunkFiles = [];

$baseData = new DocumentData(
    fields: [
        'class_name' => '9-A',
        'achievement_en' => 'Awarded for securing First Position in the Annual Examination 2026.',
        'achievement_ur' => 'سالانہ امتحان 2026 میں پہلی پوزیشن حاصل کرنے پر عطا کیا گیا۔',
        'remarks_en' => 'Consistent effort throughout the year.',
        'remarks_ur' => 'عائشہ نے اس سال بہت محنت کی۔',
        'issued_date' => '24 Dec 2026',
    ],
    titleEn: 'Certificate of Merit',
    titleUr: 'سند امتیاز',
    subjectType: 'user',
    subjectId: $student->id,
    institutionId: $institution->id,
    branchId: $branch->id,
    holderName: 'Ayesha Khan',
    holderNameUr: 'عائشہ خان',
);

$chunksDir = $outDir.'/batch-chunks';
if (! is_dir($chunksDir)) {
    mkdir($chunksDir, 0755, true);
}

for ($offset = 0; $offset < $count; $offset += $chunkSize) {
    $items = [];
    $limit = min($chunkSize, $count - $offset);
    for ($i = 0; $i < $limit; $i++) {
        $seq = $offset + $i + 1;
        $composed = $composer->compose(
            documentTypeKey: 'test_certificate',
            data: $baseData,
            localeMode: DocumentLocaleMode::Bilingual,
            serialNo: sprintf('TC-MAIN-2026-%04d', $seq),
            verificationCode: sprintf('BR%010d', $seq),
            printedByName: $principal->name,
            institutionId: $institution->id,
            branchId: $branch->id,
        );
        $items[] = [
            'html' => $composed->html,
            'options' => $composed->pdfOptions,
        ];
    }

    $t0 = hrtime(true);
    $rendered = $renderer->renderManyConcurrent($items, $concurrency);
    $renderNs += hrtime(true) - $t0;

    $chunkPdfs = [];
    foreach ($rendered as $r) {
        $latenciesMs[] = $r['duration_ms'];
        $chunkPdfs[] = $r['pdf'];
    }

    $t1 = hrtime(true);
    $mergedChunk = $renderer->merge($chunkPdfs);
    $mergeNs += hrtime(true) - $t1;

    $chunkPath = sprintf('%s/chunk_%04d.pdf', $chunksDir, intdiv($offset, $chunkSize) + 1);
    file_put_contents($chunkPath, $mergedChunk);
    $chunkFiles[] = $chunkPath;
    unset($items, $rendered, $chunkPdfs, $mergedChunk);
}

$chunkPayloads = [];
foreach ($chunkFiles as $cf) {
    $bytes = file_get_contents($cf);
    if ($bytes !== false) {
        $chunkPayloads[] = $bytes;
    }
}

$t2 = hrtime(true);
$finalPdf = $renderer->merge($chunkPayloads);
$mergeNs += hrtime(true) - $t2;

$finalPath = $outDir.'/test-certificate-1000-merged.pdf';
file_put_contents($finalPath, $finalPdf);
$finalBytes = strlen($finalPdf);
unset($chunkPayloads, $finalPdf);

foreach ($chunkFiles as $cf) {
    @unlink($cf);
}
@rmdir($chunksDir);

$totalSec = (hrtime(true) - $batchStart) / 1_000_000_000.0;
sort($latenciesMs);
$p50 = $latenciesMs[(int) max(0, ceil(0.50 * count($latenciesMs)) - 1)];
$p95 = $latenciesMs[(int) max(0, ceil(0.95 * count($latenciesMs)) - 1)];
$max = $latenciesMs[count($latenciesMs) - 1];
$peakMb = memory_get_peak_usage(true) / (1024 * 1024);

$summary[] = sprintf('BATCH count=%d chunk_size=%d chunks=%d concurrency=%d', $count, $chunkSize, count($chunkFiles), $concurrency);
$summary[] = sprintf('BATCH single_p50_ms=%.2f single_p95_ms=%.2f single_max_ms=%.2f', $p50, $p95, $max);
$summary[] = sprintf('BATCH render_s=%.3f merge_s=%.3f total_s=%.3f output_bytes=%d output_mb=%.2f peak_mb=%.2f', $renderNs / 1e9, $mergeNs / 1e9, $totalSec, $finalBytes, $finalBytes / (1024 * 1024), $peakMb);

file_put_contents($outDir.'/summary.txt', implode("\n", $summary)."\n");
echo implode("\n", $summary)."\n";
