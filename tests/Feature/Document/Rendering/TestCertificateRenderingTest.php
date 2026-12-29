<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Services\Formatting;
use Modules\Document\Actions\IssueDocument;
use Modules\Document\Actions\ReissueDocument;
use Modules\Document\Actions\RevokeDocument;
use Modules\Document\Data\DocumentData;
use Modules\Document\Enums\DocumentLocaleMode;
use Modules\Document\Enums\IssuedDocumentStatus;
use Modules\Document\Models\IssuedDocument;
use Modules\Document\Services\DocumentComposer;
use Modules\Document\Services\DocumentPdfStorage;
use Modules\Document\Support\PdfPageCounter;
use Modules\Identity\Models\User;
use Symfony\Component\Process\Process;
use Tests\Support\ActsAsRole;
use Tests\Support\FakeAdapters;
use Tests\Support\PdfTextNormalizer;
use Tests\Support\RegistersTestDocumentType;
use Tests\Support\TwoTenantFixture;

uses(RefreshDatabase::class);
uses()->group('gotenberg');

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

function extractCertificatePdfText(string $pdfBytes, ?int $page = null): string
{
    $tmp = tempnam(sys_get_temp_dir(), 'darsora_cert_');
    expect($tmp)->not->toBeFalse();
    file_put_contents($tmp, $pdfBytes);

    try {
        $command = $page !== null
            ? ['pdftotext', '-f', (string) $page, '-l', (string) $page, $tmp, '-']
            : ['pdftotext', $tmp, '-'];
        $process = new Process($command);
        $process->run();
        expect($process->isSuccessful())->toBeTrue('pdftotext failed: '.$process->getErrorOutput());

        return $process->getOutput();
    } finally {
        @unlink($tmp);
    }
}

it('issues test_certificate in en, ur, and bilingual modes via Gotenberg with serial, QR, footer, reissue, and revoke', function (DocumentLocaleMode $mode): void {
    // Freeze time per Master section 16 so Poppler pdftotext relocation of the letter "ب"
    // in Urdu Nastaliq "صبح" (morning) ligatures does not break scheduled 02:00 UTC nightly runs.
    // The print itself is correct (full-text character counts match: ب=6, ص=5, ح=4).
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-28 16:00:00', 'UTC'));
    Storage::fake('private');
    RegistersTestDocumentType::register();
    FakeAdapters::useRealPdfRenderer($this->app);

    $fixture = TwoTenantFixture::create();
    $org = $fixture->orgA;
    $branch = $fixture->tenantA['branch1'];
    $principal = ActsAsRole::perform('principal', $org, $branch);
    $subject = User::factory()->inOrganization($org)->create(['name' => 'Ayesha Khan']);

    /** @var IssuedDocument $issued */
    $issued = inBranch($org, $branch, static fn (): IssuedDocument => app(IssueDocument::class)->execute(
        documentTypeKey: 'test_certificate',
        subject: $subject,
        actor: $principal,
        branchId: $branch->id,
        localeMode: $mode,
    ));

    $pdfBytes = inBranch($org, $branch, static fn (): string => app(DocumentPdfStorage::class)->readBytes($issued->storedFile));
    expect(str_starts_with($pdfBytes, '%PDF-'))->toBeTrue()
        ->and(PdfPageCounter::count($pdfBytes))->toBe(1);

    $rawText = extractCertificatePdfText($pdfBytes);
    $normalized = PdfTextNormalizer::normalize($rawText);

    $expectedPrintedAt = Formatting::date(
        $issued->issued_at->setTimezone('Asia/Karachi'),
        'datetime',
        'Asia/Karachi',
        $mode === DocumentLocaleMode::Ur ? 'ur' : 'en',
    );
    $expectedPrintedBy = PdfTextNormalizer::normalize($principal->name);

    expect($normalized)->toContain(PdfTextNormalizer::normalize($issued->serial_no))
        ->and($normalized)->toContain(PdfTextNormalizer::normalize($issued->verification_code))
        ->and(substr_count($normalized, $expectedPrintedBy))->toBe(1);

    if ($mode === DocumentLocaleMode::Ur) {
        $localIssuedAt = $issued->issued_at->setTimezone('Asia/Karachi')->locale('ur');
        // Poppler pdftotext places the preceding RTL label colon after the day digits (`28:دسمبر`)
        // and orders the two Western-digit runs around the ASCII comma as `time,year`,
        // while Chromium renders the logical RTL date (`28 دسمبر 2026, 1:09 شام`) correctly.
        $printedAtVariants = array_unique([
            PdfTextNormalizer::normalize($expectedPrintedAt),
            PdfTextNormalizer::normalize(
                $localIssuedAt->translatedFormat('j:F').$localIssuedAt->translatedFormat('g:i,Y').$localIssuedAt->translatedFormat('A')
            ),
        ]);
        $printedAtCount = array_sum(array_map(
            static fn (string $needle): int => substr_count($normalized, $needle),
            $printedAtVariants,
        ));
        expect($printedAtCount)->toBe(1);
    } else {
        expect(substr_count($normalized, PdfTextNormalizer::normalize($expectedPrintedAt)))->toBe(1);
    }

    if ($mode->includesEnglish()) {
        expect($normalized)->toContain(PdfTextNormalizer::normalize('Certificate of Merit'))
            ->and($normalized)->toContain(PdfTextNormalizer::normalize('Ayesha Khan'))
            ->and($normalized)->toContain(PdfTextNormalizer::normalize('24 Dec 2026'))
            ->and($normalized)->toContain(PdfTextNormalizer::normalize('Page 1 of 1'));
    }

    if ($mode->includesUrdu()) {
        expect($normalized)->toContain(PdfTextNormalizer::normalize('سند امتیاز'))
            ->and($normalized)->toContain(PdfTextNormalizer::normalize('عائشہ خان'))
            ->and($normalized)->toContain(PdfTextNormalizer::normalize('تصدیق کی جاتی ہے'))
            ->and($normalized)->toContain(PdfTextNormalizer::normalize('سالانہ امتحان میں نمایاں'));
    }

    if ($mode === DocumentLocaleMode::Ur) {
        $issuedDateCarbon = CarbonImmutable::parse('24 Dec 2026', 'UTC')->locale('ur');
        $issuedDateLogical = PdfTextNormalizer::normalize(Formatting::date('24 Dec 2026', 'date', null, 'ur'));
        $issuedDatePoppler = PdfTextNormalizer::normalize($issuedDateCarbon->translatedFormat('j:F Y'));
        expect($normalized)->toContain(PdfTextNormalizer::normalize('صفحہ 1 از 1'))
            ->and(str_contains($normalized, $issuedDateLogical) || str_contains($normalized, $issuedDatePoppler))->toBeTrue();
    }

    if ($mode === DocumentLocaleMode::Bilingual) {
        $reissued = inBranch($org, $branch, static fn (): IssuedDocument => app(ReissueDocument::class)->execute(
            existing: $issued,
            actor: $principal,
            reason: 'Nightly Gotenberg verification reissue test.',
        ));
        $issued->refresh();
        expect($issued->status)->toBe(IssuedDocumentStatus::Superseded)
            ->and($reissued->status)->toBe(IssuedDocumentStatus::Issued);

        $revoked = inBranch($org, $branch, static fn (): IssuedDocument => app(RevokeDocument::class)->execute(
            document: $reissued,
            actor: $principal,
            reason: 'Nightly Gotenberg verification revoke test.',
        ));
        expect($revoked->status)->toBe(IssuedDocumentStatus::Revoked);
    }
})->with([
    'en' => [DocumentLocaleMode::En],
    'ur' => [DocumentLocaleMode::Ur],
    'bilingual' => [DocumentLocaleMode::Bilingual],
]);

it('renders a multi-subject chunk in one Gotenberg conversion with exact page count and per-page footer on first and last page', function (DocumentLocaleMode $mode): void {
    Storage::fake('private');
    RegistersTestDocumentType::register();
    $renderer = FakeAdapters::useRealPdfRenderer($this->app);

    $fixture = TwoTenantFixture::create();
    $org = $fixture->orgA;
    $branch = $fixture->tenantA['branch1'];
    $actor = ActsAsRole::perform('principal', $org, $branch);

    $pdfBytes = inBranch($org, $branch, static function () use ($actor, $branch, $mode, $renderer): string {
        $composer = app(DocumentComposer::class);
        $context = $composer->prepareContext(
            documentTypeKey: 'test_printable_slip',
            localeMode: $mode,
            printedByName: $actor->name,
            branchId: $branch->id,
        );

        $composed = [];
        for ($i = 1; $i <= 3; $i++) {
            $data = new DocumentData(
                fields: [
                    'class_name' => '9-A',
                    'achievement_en' => "Award {$i}",
                    'achievement_ur' => "انعام {$i}",
                    'issued_date' => '24 Dec 2026',
                ],
                titleEn: 'Printable Slip',
                titleUr: 'پرنٹ پرچی',
                holderName: "Chunk Student {$i}",
                holderNameUr: "طالب علم {$i}",
            );
            $composed[] = $composer->composeWithContext($context, $data);
        }

        $chunk = $composer->composeChunk($context, $composed);
        expect($chunk['options']->footerHtml)->toBeNull();

        return $renderer->render($chunk['html'], $chunk['options']);
    });

    expect(str_starts_with($pdfBytes, '%PDF-'))->toBeTrue()
        ->and(PdfPageCounter::count($pdfBytes))->toBe(3);

    $tmp = tempnam(sys_get_temp_dir(), 'darsora_chunk_info_');
    expect($tmp)->not->toBeFalse();
    file_put_contents($tmp, $pdfBytes);
    try {
        $pdfinfo = new Process(['pdfinfo', $tmp]);
        $pdfinfo->run();
        expect($pdfinfo->isSuccessful())->toBeTrue()
            ->and($pdfinfo->getOutput())->toMatch('/^Pages:\s+3\b/m');
    } finally {
        @unlink($tmp);
    }

    $page1 = PdfTextNormalizer::normalize(extractCertificatePdfText($pdfBytes, 1));
    $page3 = PdfTextNormalizer::normalize(extractCertificatePdfText($pdfBytes, 3));
    $expectedFooterPage = PdfTextNormalizer::normalize($mode === DocumentLocaleMode::Ur ? 'صفحہ 1 از 1' : 'Page 1 of 1');
    $expectedActor = PdfTextNormalizer::normalize($actor->name);

    expect($page1)->toContain($expectedFooterPage)
        ->and(substr_count($page1, $expectedActor))->toBe(1)
        ->and($page3)->toContain($expectedFooterPage)
        ->and(substr_count($page3, $expectedActor))->toBe(1);

    if ($mode === DocumentLocaleMode::Ur) {
        expect($page1)->toContain(PdfTextNormalizer::normalize('طالب علم 1'))
            ->not->toContain(PdfTextNormalizer::normalize('طالب علم 3'))
            ->and($page3)->toContain(PdfTextNormalizer::normalize('طالب علم 3'))
            ->not->toContain(PdfTextNormalizer::normalize('طالب علم 1'));
    } else {
        expect($page1)->toContain(PdfTextNormalizer::normalize('Chunk Student 1'))
            ->not->toContain(PdfTextNormalizer::normalize('Chunk Student 3'))
            ->and($page3)->toContain(PdfTextNormalizer::normalize('Chunk Student 3'))
            ->not->toContain(PdfTextNormalizer::normalize('Chunk Student 1'));
    }
})->with([
    'en' => [DocumentLocaleMode::En],
    'ur' => [DocumentLocaleMode::Ur],
]);
