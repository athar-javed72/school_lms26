<?php

declare(strict_types=1);

namespace Modules\Document\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Core\Enums\FilePurpose;
use Modules\Core\Enums\FileScanStatus;
use Modules\Core\Models\FileAttachment;
use Modules\Core\Models\StoredFile;
use Modules\Core\Tenancy\Tenancy;
use RuntimeException;
use Throwable;

final class DocumentPdfStorage
{
    public function storePdfBytes(
        string $pdfBytes,
        string $originalName,
        ?Model $attachable = null,
        string $collection = 'documents',
        ?int $userId = null,
    ): StoredFile {
        $context = Tenancy::current();
        $organizationId = $context->requireOrganization();
        $organizationUuid = $this->resolveOrganizationUuid($organizationId, $context->organizationUuid);

        $disk = (string) config('uploads.disk', 'private');
        $fileUlid = (string) Str::ulid();
        $now = now('UTC');
        $path = sprintf(
            'org/%s/document/%s/%s/%s.pdf',
            $organizationUuid,
            $now->format('Y'),
            $now->format('m'),
            $fileUlid,
        );

        Storage::disk($disk)->put($path, $pdfBytes);

        $actorId = $userId ?? $context->userId;

        try {
            /** @var StoredFile $storedFile */
            $storedFile = StoredFile::query()->create([
                'uuid' => $fileUlid,
                'disk' => $disk,
                'path' => $path,
                'original_name' => mb_substr($this->sanitizeFilename($originalName), 0, 255),
                'mime_type' => 'application/pdf',
                'size_bytes' => strlen($pdfBytes),
                'checksum_sha256' => hash('sha256', $pdfBytes),
                'image_width' => null,
                'image_height' => null,
                'scan_status' => FileScanStatus::Skipped,
                'purpose' => FilePurpose::GeneratedPdf,
                'created_by' => $actorId,
                'updated_by' => $actorId,
            ]);

            if ($attachable !== null) {
                $this->attach($storedFile, $attachable, $collection, $actorId);
            }

            return $storedFile;
        } catch (Throwable $e) {
            Storage::disk($disk)->delete($path);
            throw $e;
        }
    }

    public function attach(
        StoredFile $storedFile,
        Model $attachable,
        string $collection = 'documents',
        ?int $userId = null,
    ): FileAttachment {
        $attachableKey = $attachable->getKey();
        $actorId = $userId ?? Tenancy::current()->userId;

        /** @var FileAttachment $attachment */
        $attachment = FileAttachment::query()->create([
            'stored_file_id' => $storedFile->id,
            'attachable_type' => $attachable->getMorphClass(),
            'attachable_id' => is_numeric($attachableKey) ? (int) $attachableKey : 0,
            'collection' => $collection,
            'sort_order' => 0,
            'created_by' => $actorId,
            'updated_by' => $actorId,
        ]);

        return $attachment;
    }

    public function readBytes(StoredFile $storedFile): string
    {
        $bytes = Storage::disk($storedFile->disk)->get($storedFile->path);
        if (! is_string($bytes)) {
            throw new RuntimeException("Unable to read stored PDF [{$storedFile->uuid}].");
        }

        return $bytes;
    }

    public function deleteStoredFile(StoredFile $storedFile): void
    {
        Storage::disk($storedFile->disk)->delete($storedFile->path);
    }

    public function imageDataUri(StoredFile $storedFile): ?string
    {
        $disk = Storage::disk($storedFile->disk);
        if (! $disk->exists($storedFile->path)) {
            return null;
        }

        $bytes = $disk->get($storedFile->path);
        if (! is_string($bytes) || $bytes === '') {
            return null;
        }

        return 'data:'.$storedFile->mime_type.';base64,'.base64_encode($bytes);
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

    private function sanitizeFilename(string $name): string
    {
        $clean = preg_replace('/[^A-Za-z0-9._-]+/', '-', trim($name)) ?? 'document.pdf';
        $clean = trim($clean, '-.');

        if ($clean === '') {
            $clean = 'document';
        }

        return str_ends_with(strtolower($clean), '.pdf') ? $clean : $clean.'.pdf';
    }
}
