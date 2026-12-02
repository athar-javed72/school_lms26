<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Modules\Core\Adapters\VirusScanning\NullScanner;
use Modules\Core\Contracts\VirusScanner;
use Modules\Core\Enums\FilePurpose;
use Modules\Core\Enums\FileScanStatus;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Models\FileAttachment;
use Modules\Core\Models\StoredFile;
use Modules\Core\Tenancy\Tenancy;
use RuntimeException;
use Throwable;

final class FileStorageService
{
    public function __construct(
        private readonly ImageProcessor $imageProcessor,
        private readonly VirusScanner $virusScanner,
    ) {}

    public function store(
        UploadedFile $file,
        FilePurpose $purpose,
        string $module,
        ?Model $attachable = null,
        ?string $collection = null,
        ?int $maxBytesOverride = null,
    ): StoredFile {
        $context = Tenancy::current();
        $organizationId = $context->requireOrganization();
        $organizationUuid = $this->resolveOrganizationUuid($organizationId, $context->organizationUuid);

        $realPath = $file->getRealPath();
        if ($realPath === false || ! is_file($realPath)) {
            throw new DomainRuleViolation(
                errorCode: 'core.invalid_file_type',
                translationKey: 'core::errors.invalid_file_type',
            );
        }

        $clientExtension = strtolower($file->getClientOriginalExtension());
        $detectedMime = $this->detectMime($realPath, $file);

        $this->rejectSvg($clientExtension, $detectedMime, $realPath);
        $this->validateSize($file, $purpose, $maxBytesOverride);
        $this->validateExtensionAndMime($purpose, $clientExtension, $detectedMime);

        $scanStatus = $this->scanFile($realPath);

        $rawBytes = file_get_contents($realPath);
        if ($rawBytes === false) {
            throw new RuntimeException('Unable to read uploaded file contents.');
        }

        $extension = $clientExtension === 'jpeg' ? 'jpg' : $clientExtension;
        $mimeType = $detectedMime;
        $imageWidth = null;
        $imageHeight = null;

        if ($this->isImageExtension($extension)) {
            /** @var array{width?: int, height?: int} $dimensions */
            $dimensions = config("uploads.image_max_dimensions.{$purpose->value}", [
                'width' => 2400,
                'height' => 2400,
            ]);

            $processed = $this->imageProcessor->process(
                rawBytes: $rawBytes,
                targetExtension: $extension,
                maxWidth: (int) ($dimensions['width'] ?? 2400),
                maxHeight: (int) ($dimensions['height'] ?? 2400),
            );

            $rawBytes = $processed->contents;
            $mimeType = $processed->mimeType;
            $extension = $processed->extension;
            $imageWidth = $processed->width;
            $imageHeight = $processed->height;
        }

        $sizeBytes = strlen($rawBytes);
        $maxBytes = $maxBytesOverride ?? (int) config("uploads.max_bytes.{$purpose->value}", 10 * 1024 * 1024);
        if ($sizeBytes <= 0 || $sizeBytes > $maxBytes) {
            throw new DomainRuleViolation(
                errorCode: 'core.file_too_large',
                translationKey: 'core::errors.file_too_large',
            );
        }

        $checksum = hash('sha256', $rawBytes);
        $fileUlid = (string) Str::ulid();
        $moduleSlug = Str::kebab(Str::camel($module));
        $now = now('UTC');

        $disk = (string) config('uploads.disk', 'private');
        $path = sprintf(
            'org/%s/%s/%s/%s/%s.%s',
            $organizationUuid,
            $moduleSlug,
            $now->format('Y'),
            $now->format('m'),
            $fileUlid,
            $extension,
        );

        Storage::disk($disk)->put($path, $rawBytes);

        try {
            return DB::transaction(function () use (
                $fileUlid,
                $disk,
                $path,
                $file,
                $mimeType,
                $sizeBytes,
                $checksum,
                $imageWidth,
                $imageHeight,
                $scanStatus,
                $purpose,
                $context,
                $attachable,
                $collection,
            ): StoredFile {
                /** @var StoredFile $storedFile */
                $storedFile = StoredFile::query()->create([
                    'uuid' => $fileUlid,
                    'disk' => $disk,
                    'path' => $path,
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'mime_type' => $mimeType,
                    'size_bytes' => $sizeBytes,
                    'checksum_sha256' => $checksum,
                    'image_width' => $imageWidth,
                    'image_height' => $imageHeight,
                    'scan_status' => $scanStatus,
                    'purpose' => $purpose,
                    'created_by' => $context->userId,
                    'updated_by' => $context->userId,
                ]);

                if ($attachable !== null) {
                    $attachableKey = $attachable->getKey();
                    FileAttachment::query()->create([
                        'stored_file_id' => $storedFile->id,
                        'attachable_type' => $attachable->getMorphClass(),
                        'attachable_id' => is_numeric($attachableKey) ? (int) $attachableKey : 0,
                        'collection' => $collection ?? $purpose->defaultCollection(),
                        'sort_order' => 0,
                        'created_by' => $context->userId,
                        'updated_by' => $context->userId,
                    ]);
                }

                return $storedFile;
            });
        } catch (Throwable $e) {
            Storage::disk($disk)->delete($path);
            throw $e;
        }
    }

    public function temporaryUrl(
        StoredFile $file,
        Authenticatable|int|null $user = null,
        ?int $minutes = null,
    ): string {
        $userId = match (true) {
            is_int($user) => $user,
            $user instanceof Authenticatable => $user->getAuthIdentifier(),
            default => Auth::id() ?? Tenancy::current()->userId,
        };

        if (! is_int($userId) && ! is_string($userId)) {
            throw new RuntimeException('A user identifier is required to issue a signed file download URL.');
        }

        $ttlMinutes = $minutes ?? (int) config('uploads.signed_url_ttl_minutes', 5);

        return URL::temporarySignedRoute(
            name: 'core.files.show',
            expiration: now()->addMinutes($ttlMinutes),
            parameters: [
                'stored_file' => $file->uuid,
                'uid' => (string) $userId,
            ],
        );
    }

    private function resolveOrganizationUuid(int $organizationId, ?string $contextUuid): string
    {
        if (is_string($contextUuid) && $contextUuid !== '') {
            return $contextUuid;
        }

        $orgModel = Relation::getMorphedModel('organization');
        if ($orgModel !== null && is_subclass_of($orgModel, Model::class)) {
            $uuid = $orgModel::query()->whereKey($organizationId)->value('uuid');
            if (is_string($uuid) && $uuid !== '') {
                return $uuid;
            }
        }

        throw new RuntimeException("Unable to resolve UUID for organization [{$organizationId}].");
    }

    private function detectMime(string $realPath, UploadedFile $file): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detected = $finfo->file($realPath);

        if (is_string($detected) && $detected !== '') {
            return strtolower($detected);
        }

        $fallback = $file->getMimeType();

        return is_string($fallback) ? strtolower($fallback) : 'application/octet-stream';
    }

    private function rejectSvg(string $clientExtension, string $detectedMime, string $realPath): void
    {
        if (in_array($clientExtension, ['svg', 'svgz'], true) || str_contains($detectedMime, 'svg')) {
            throw new DomainRuleViolation(
                errorCode: 'core.svg_not_allowed',
                translationKey: 'core::errors.svg_not_allowed',
            );
        }

        $handle = fopen($realPath, 'rb');
        if ($handle === false) {
            return;
        }

        try {
            $head = fread($handle, 512);
        } finally {
            fclose($handle);
        }

        if (is_string($head) && preg_match('/(?:<svg\b|<!DOCTYPE\s+svg\b)/i', $head) === 1) {
            throw new DomainRuleViolation(
                errorCode: 'core.svg_not_allowed',
                translationKey: 'core::errors.svg_not_allowed',
            );
        }
    }

    private function validateSize(UploadedFile $file, FilePurpose $purpose, ?int $maxBytesOverride): void
    {
        $size = $file->getSize();
        $maxBytes = $maxBytesOverride ?? (int) config("uploads.max_bytes.{$purpose->value}", 10 * 1024 * 1024);

        if (! is_int($size) || $size <= 0 || $size > $maxBytes) {
            throw new DomainRuleViolation(
                errorCode: 'core.file_too_large',
                translationKey: 'core::errors.file_too_large',
            );
        }
    }

    private function validateExtensionAndMime(
        FilePurpose $purpose,
        string $clientExtension,
        string $detectedMime,
    ): void {
        if ($clientExtension === '' || ! in_array($clientExtension, $purpose->allowedExtensions(), true)) {
            throw new DomainRuleViolation(
                errorCode: 'core.invalid_file_type',
                translationKey: 'core::errors.invalid_file_type',
            );
        }

        $allowedMimes = $purpose->allowedMimesForExtension($clientExtension);
        if (! in_array($detectedMime, $allowedMimes, true)) {
            throw new DomainRuleViolation(
                errorCode: 'core.invalid_file_type',
                translationKey: 'core::errors.invalid_file_type',
            );
        }
    }

    private function scanFile(string $realPath): FileScanStatus
    {
        if ($this->virusScanner instanceof NullScanner) {
            return FileScanStatus::Skipped;
        }

        if (! $this->virusScanner->scan($realPath)) {
            throw new DomainRuleViolation(
                errorCode: 'core.infected_file',
                translationKey: 'core::errors.infected_file',
            );
        }

        return FileScanStatus::Clean;
    }

    private function isImageExtension(string $extension): bool
    {
        return in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true);
    }
}
