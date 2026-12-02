<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Modules\Core\Contracts\VirusScanner;
use Modules\Core\Enums\FilePurpose;
use Modules\Core\Enums\FileScanStatus;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Services\FileStorageService;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Models\User;
use Modules\Organization\Models\Branch;
use Tests\Support\TwoTenantFixture;

/**
 * Build a minimal valid JPEG containing real EXIF GPS coordinates (31°32'58"N, 74°20'37"E).
 */
function buildJpegWithExifGps(int $width = 120, int $height = 80): string
{
    $image = imagecreatetruecolor($width, $height);
    expect($image)->not->toBeFalse();

    $teal = imagecolorallocate($image, 8, 129, 120);
    imagefilledrectangle($image, 0, 0, $width, $height, (int) $teal);

    ob_start();
    imagejpeg($image, null, 90);
    $jpeg = (string) ob_get_clean();
    imagedestroy($image);

    // Big-endian TIFF + IFD0 pointing to GPS IFD at offset 26
    $tiffHeader = 'MM'.pack('n', 42).pack('N', 8);
    $ifd0 = pack('n', 1)
        .pack('nnNN', 0x8825, 4, 1, 26)
        .pack('N', 0);

    // GPS IFD at offset 26: 4 tags (4 * 12 + 2 + 4 = 54 bytes -> values start at 80)
    $gpsIfd = pack('n', 4)
        .pack('nnN', 0x0001, 2, 2)."N\x00\x00\x00"
        .pack('nnNN', 0x0002, 5, 3, 80)
        .pack('nnN', 0x0003, 2, 2)."E\x00\x00\x00"
        .pack('nnNN', 0x0004, 5, 3, 104)
        .pack('N', 0);

    $latData = pack('NN', 31, 1).pack('NN', 32, 1).pack('NN', 58, 1);
    $lonData = pack('NN', 74, 1).pack('NN', 20, 1).pack('NN', 37, 1);

    $exifPayload = "Exif\x00\x00".$tiffHeader.$ifd0.$gpsIfd.$latData.$lonData;
    $app1Segment = "\xFF\xE1".pack('n', strlen($exifPayload) + 2).$exifPayload;

    return "\xFF\xD8".$app1Segment.substr($jpeg, 2);
}

function makeTempUploadedFile(string $bytes, string $originalName, string $mime): UploadedFile
{
    $tmp = tempnam(sys_get_temp_dir(), 'darsora_up_');
    expect($tmp)->not->toBeFalse();
    file_put_contents((string) $tmp, $bytes);

    return new UploadedFile((string) $tmp, $originalName, $mime, null, true);
}

it('rejects SVG uploads regardless of extension or spoofed MIME', function (): void {
    Storage::fake('private');
    $fixture = TwoTenantFixture::create();

    inTenant($fixture->orgA, static function (): void {
        $service = app(FileStorageService::class);

        $svgUpload = makeTempUploadedFile(
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
            'logo.svg',
            'image/svg+xml',
        );

        expect(static fn () => $service->store($svgUpload, FilePurpose::Photo, 'settings'))
            ->toThrow(DomainRuleViolation::class);

        $spoofedPng = makeTempUploadedFile(
            '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"></svg>',
            'logo.png',
            'image/png',
        );

        expect(static fn () => $service->store($spoofedPng, FilePurpose::Photo, 'settings'))
            ->toThrow(DomainRuleViolation::class);
    });
});

it('rejects an executable renamed to .pdf and rejects oversized files', function (): void {
    Storage::fake('private');
    $fixture = TwoTenantFixture::create();

    inTenant($fixture->orgA, static function (): void {
        $service = app(FileStorageService::class);

        // DOS/PE MZ executable header spoofed as .pdf
        $exeBytes = "MZ\x90\x00\x03\x00\x00\x00\x04\x00\x00\x00\xFF\xFF\x00\x00".str_repeat("\x00", 64);
        $spoofedPdf = makeTempUploadedFile($exeBytes, 'malware.pdf', 'application/pdf');

        expect(static fn () => $service->store($spoofedPdf, FilePurpose::Document, 'admission'))
            ->toThrow(DomainRuleViolation::class);

        $validPdfBytes = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
        $oversizedPdf = makeTempUploadedFile($validPdfBytes, 'large.pdf', 'application/pdf');

        expect(static fn () => $service->store($oversizedPdf, FilePurpose::Document, 'admission', maxBytesOverride: 16))
            ->toThrow(DomainRuleViolation::class);
    });
});

it('rejects files flagged as infected by VirusScanner', function (): void {
    Storage::fake('private');
    $fixture = TwoTenantFixture::create();

    app()->bind(VirusScanner::class, static fn (): VirusScanner => new class implements VirusScanner
    {
        public function scan(string $absolutePath): bool
        {
            return false;
        }
    });

    inTenant($fixture->orgA, static function (): void {
        $service = app(FileStorageService::class);
        $pdfBytes = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
        $upload = makeTempUploadedFile($pdfBytes, 'infected.pdf', 'application/pdf');

        expect(static fn () => $service->store($upload, FilePurpose::Document, 'student'))
            ->toThrow(DomainRuleViolation::class);
    });
});

it('strips EXIF GPS data from uploaded JPEGs and stores under the canonical private path', function (): void {
    Storage::fake('private');
    $fixture = TwoTenantFixture::create();
    $user = User::factory()->inOrganization($fixture->orgA)->create();

    $jpegWithGps = buildJpegWithExifGps(2000, 1200);
    $beforePath = tempnam(sys_get_temp_dir(), 'darsora_exif_before_');
    file_put_contents((string) $beforePath, $jpegWithGps);
    $beforeExif = @exif_read_data((string) $beforePath);
    expect($beforeExif)->toBeArray()
        ->and($beforeExif)->toHaveKey('GPSLatitude')
        ->and($beforeExif)->toHaveKey('GPSLongitude');
    @unlink((string) $beforePath);

    inTenant($fixture->orgA, static function () use ($fixture, $user, $jpegWithGps): void {
        Tenancy::current()->userId = $user->id;
        $service = app(FileStorageService::class);

        $upload = makeTempUploadedFile($jpegWithGps, 'campus-photo.jpg', 'image/jpeg');
        $stored = $service->store($upload, FilePurpose::Photo, 'student', $fixture->tenantA['branch1']);

        $expectedPrefix = sprintf('org/%s/student/%s/%s/', $fixture->orgA->uuid, now('UTC')->format('Y'), now('UTC')->format('m'));
        expect($stored->disk)->toBe('private')
            ->and(str_starts_with($stored->path, $expectedPrefix))->toBeTrue()
            ->and(str_ends_with($stored->path, "{$stored->uuid}.jpg"))->toBeTrue()
            ->and($stored->scan_status)->toBe(FileScanStatus::Skipped)
            ->and($stored->image_width)->toBeLessThanOrEqual(1600)
            ->and($stored->image_height)->toBeLessThanOrEqual(1600)
            ->and(Storage::disk('private')->exists($stored->path))->toBeTrue();

        $storedBytes = Storage::disk('private')->get($stored->path);
        expect($storedBytes)->not->toContain("Exif\x00\x00");

        $afterPath = tempnam(sys_get_temp_dir(), 'darsora_exif_after_');
        file_put_contents((string) $afterPath, $storedBytes);
        $afterExif = @exif_read_data((string) $afterPath);
        @unlink((string) $afterPath);

        if (is_array($afterExif)) {
            expect($afterExif)->not->toHaveKey('GPSLatitude')
                ->and($afterExif)->not->toHaveKey('GPSLongitude');
        }
    });
});

it('serves signed URLs only to the bound user in the same tenant when attachable policy passes', function (): void {
    Storage::fake('private');
    $fixture = TwoTenantFixture::create();

    $ownerUser = User::factory()->inOrganization($fixture->orgA)->create();
    $otherUserSameTenant = User::factory()->inOrganization($fixture->orgA)->create();
    $otherTenantUser = User::factory()->inOrganization($fixture->orgB)->create();

    $policy = new class
    {
        public function view(User $user, Branch $branch): bool
        {
            return (int) $user->organization_id === (int) $branch->organization_id
                && str_contains((string) $user->email, 'allowed');
        }
    };

    Gate::policy(Branch::class, $policy::class);

    $ownerUser->update(['email' => 'allowed-owner@alpha.darsora.test']);

    $pdfFile = null;
    $photoFile = null;

    inTenant($fixture->orgA, static function () use ($fixture, $ownerUser, &$pdfFile, &$photoFile): void {
        Tenancy::current()->userId = $ownerUser->id;
        $service = app(FileStorageService::class);

        $pdfBytes = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
        $pdfFile = $service->store(
            makeTempUploadedFile($pdfBytes, 'challan.pdf', 'application/pdf'),
            FilePurpose::Document,
            'fee',
            $fixture->tenantA['branch1'],
        );

        $photoFile = $service->store(
            makeTempUploadedFile(buildJpegWithExifGps(200, 150), 'avatar.jpg', 'image/jpeg'),
            FilePurpose::Photo,
            'student',
            $fixture->tenantA['branch1'],
        );
    });

    $hostA = $fixture->tenantA['domain']->domain;
    $hostB = $fixture->tenantB['domain']->domain;

    URL::forceRootUrl("http://{$hostA}");

    try {
        $pdfUrl = app(FileStorageService::class)->temporaryUrl($pdfFile, $ownerUser);
        $photoUrl = app(FileStorageService::class)->temporaryUrl($photoFile, $ownerUser);
    } finally {
        URL::forceRootUrl(null);
    }

    $pdfPathAndQuery = parse_url($pdfUrl, PHP_URL_PATH).'?'.parse_url($pdfUrl, PHP_URL_QUERY);
    $photoPathAndQuery = parse_url($photoUrl, PHP_URL_PATH).'?'.parse_url($photoUrl, PHP_URL_QUERY);

    // Same user on tenant A host succeeds with Content-Disposition: attachment for PDF and inline for JPEG.
    $pdfResponse = $this->actingAs($ownerUser)->get("http://{$hostA}{$pdfPathAndQuery}");
    $pdfResponse->assertOk();
    expect((string) $pdfResponse->headers->get('Content-Disposition'))->toStartWith('attachment');

    $photoResponse = $this->actingAs($ownerUser)->get("http://{$hostA}{$photoPathAndQuery}");
    $photoResponse->assertOk();
    expect((string) $photoResponse->headers->get('Content-Disposition'))->toStartWith('inline');

    // Different user in same tenant fails with 403.
    $this->actingAs($otherUserSameTenant)
        ->get("http://{$hostA}{$pdfPathAndQuery}")
        ->assertForbidden();

    // Policy failure for bound user also fails with 403.
    $ownerUser->update(['email' => 'revoked-owner@alpha.darsora.test']);
    $this->actingAs($ownerUser)
        ->get("http://{$hostA}{$pdfPathAndQuery}")
        ->assertForbidden();
    $ownerUser->update(['email' => 'allowed-owner@alpha.darsora.test']);

    // Different tenant host fails with 404 (DEC-27).
    $this->actingAs($otherTenantUser)
        ->get("http://{$hostB}{$pdfPathAndQuery}")
        ->assertNotFound();

    // Tampered signature fails with 403.
    $this->actingAs($ownerUser)
        ->get("http://{$hostA}{$pdfPathAndQuery}tampered")
        ->assertForbidden();
});
