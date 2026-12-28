<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Document\Actions\IssueDocument;
use Modules\Document\Actions\ReissueDocument;
use Modules\Document\Actions\RevokeDocument;
use Modules\Document\Enums\DocumentLocaleMode;
use Modules\Document\Enums\IssuedDocumentStatus;
use Modules\Document\Models\IssuedDocument;
use Modules\Document\Services\DocumentPdfStorage;
use Modules\Identity\Models\User;
use Symfony\Component\Process\Process;
use Tests\Support\ActsAsRole;
use Tests\Support\FakeAdapters;
use Tests\Support\PdfTextNormalizer;
use Tests\Support\RegistersTestDocumentType;
use Tests\Support\TwoTenantFixture;

uses(RefreshDatabase::class);
uses()->group('gotenberg');

function extractCertificatePdfText(string $pdfBytes): string
{
    $tmp = tempnam(sys_get_temp_dir(), 'darsora_cert_');
    expect($tmp)->not->toBeFalse();
    file_put_contents($tmp, $pdfBytes);

    try {
        $process = new Process(['pdftotext', $tmp, '-']);
        $process->run();
        expect($process->isSuccessful())->toBeTrue('pdftotext failed: '.$process->getErrorOutput());

        return $process->getOutput();
    } finally {
        @unlink($tmp);
    }
}

it('issues test_certificate in en, ur, and bilingual modes via Gotenberg with serial, QR, footer, reissue, and revoke', function (DocumentLocaleMode $mode): void {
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
    expect(str_starts_with($pdfBytes, '%PDF-'))->toBeTrue();

    $rawText = extractCertificatePdfText($pdfBytes);
    $normalized = PdfTextNormalizer::normalize($rawText);

    $expectedPrintedAt = $issued->issued_at->setTimezone('Asia/Karachi')->format('j M Y, g:i A');

    expect($normalized)->toContain(PdfTextNormalizer::normalize($issued->serial_no))
        ->and($normalized)->toContain(PdfTextNormalizer::normalize($issued->verification_code))
        ->and($normalized)->toContain(PdfTextNormalizer::normalize($expectedPrintedAt));

    if ($mode->includesEnglish()) {
        expect($normalized)->toContain(PdfTextNormalizer::normalize('Certificate of Merit'))
            ->and($normalized)->toContain(PdfTextNormalizer::normalize('Ayesha Khan'))
            ->and($normalized)->toContain(PdfTextNormalizer::normalize('Page 1 of 1'));
    }

    if ($mode->includesUrdu()) {
        expect($normalized)->toContain(PdfTextNormalizer::normalize('سند امتیاز'))
            ->and($normalized)->toContain(PdfTextNormalizer::normalize('عائشہ خان'))
            ->and($normalized)->toContain(PdfTextNormalizer::normalize('تصدیق کی جاتی ہے'))
            ->and($normalized)->toContain(PdfTextNormalizer::normalize('سالانہ امتحان میں نمایاں'));
    }

    if ($mode === DocumentLocaleMode::Ur) {
        expect($normalized)->toContain(PdfTextNormalizer::normalize('صفحہ 1 از 1'));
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
