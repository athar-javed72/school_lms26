<?php

declare(strict_types=1);

namespace Modules\Document\Actions;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Enums\FilePurpose;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Services\FileStorageService;
use Modules\Document\Enums\DocumentLocaleMode;
use Modules\Document\Enums\DocumentOrientation;
use Modules\Document\Enums\PdfPaperPreset;
use Modules\Document\Models\DocumentTemplate;
use Modules\Document\Services\DocumentTemplateResolver;
use Modules\Document\Services\DocumentTypeRegistry;
use Modules\Identity\Models\User;

final class SaveDocumentTemplate
{
    public function __construct(
        private readonly DocumentTypeRegistry $typeRegistry,
        private readonly DocumentTemplateResolver $templateResolver,
        private readonly FileStorageService $fileStorage,
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * Create or update a document template with optional PNG-only signature uploads.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<int, UploadedFile|null>  $signatureFiles
     */
    public function execute(
        string $documentTypeKey,
        array $attributes,
        User $actor,
        ?DocumentTemplate $existing = null,
        array $signatureFiles = [],
    ): DocumentTemplate {
        $type = $this->typeRegistry->get($documentTypeKey);

        $localeMode = DocumentLocaleMode::from((string) ($attributes['locale_mode'] ?? $type->supportedLocaleModes()[0]->value));
        if (! in_array($localeMode, $type->supportedLocaleModes(), true)) {
            throw new DomainRuleViolation(
                errorCode: 'document.unsupported_locale_mode',
                translationKey: 'document::errors.unsupported_locale_mode',
                context: ['mode' => $localeMode->value],
            );
        }

        $paperSize = PdfPaperPreset::from((string) ($attributes['paper_size'] ?? $type->paperPreset()->value));
        $orientation = DocumentOrientation::from((string) ($attributes['orientation'] ?? $type->orientation()->value));
        $institutionId = isset($attributes['institution_id']) && is_numeric($attributes['institution_id'])
            ? (int) $attributes['institution_id']
            : null;
        $isDefault = (bool) ($attributes['is_default'] ?? true);
        $name = trim((string) ($attributes['name'] ?? __($type->labelKey())));
        if ($name === '') {
            $name = __($type->labelKey());
        }

        /** @var array<string, mixed> $rawOptions */
        $rawOptions = is_array($attributes['options'] ?? null) ? $attributes['options'] : [];
        $normalizedOptions = $this->templateResolver->normalizeOptions($rawOptions, $type);

        // Enforce PNG-only private signature uploads before persisting.
        $validatedUploads = [];
        foreach ($signatureFiles as $index => $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }
            $this->assertPngSignature($file);
            $validatedUploads[$index] = $file;
        }

        return DB::transaction(function () use (
            $type,
            $existing,
            $actor,
            $institutionId,
            $name,
            $localeMode,
            $paperSize,
            $orientation,
            $isDefault,
            $normalizedOptions,
            $validatedUploads,
        ): DocumentTemplate {
            if ($isDefault) {
                DocumentTemplate::query()
                    ->where('document_type', $type->key())
                    ->where('institution_key', $institutionId ?? 0)
                    ->where('is_default', true)
                    ->when($existing !== null, static fn ($q) => $q->whereKeyNot($existing->id))
                    ->update([
                        'is_default' => false,
                        'updated_by' => (int) $actor->getAuthIdentifier(),
                    ]);
            }

            $oldValues = null;
            if ($existing !== null) {
                /** @var DocumentTemplate $template */
                $template = DocumentTemplate::query()
                    ->whereKey($existing->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $oldValues = [
                    'name' => $template->name,
                    'locale_mode' => $template->locale_mode->value,
                    'paper_size' => $template->paper_size->value,
                    'orientation' => $template->orientation->value,
                    'is_default' => $template->is_default,
                    'version' => $template->version,
                ];

                $template->fill([
                    'institution_id' => $institutionId,
                    'name' => mb_substr($name, 0, 150),
                    'locale_mode' => $localeMode,
                    'paper_size' => $paperSize,
                    'orientation' => $orientation,
                    'is_default' => $isDefault,
                    'version' => $template->version + 1,
                    'updated_by' => (int) $actor->getAuthIdentifier(),
                ]);
                $template->options = $normalizedOptions;
                $template->save();
            } else {
                /** @var DocumentTemplate $template */
                $template = DocumentTemplate::query()->create([
                    'institution_id' => $institutionId,
                    'document_type' => $type->key(),
                    'name' => mb_substr($name, 0, 150),
                    'locale_mode' => $localeMode,
                    'paper_size' => $paperSize,
                    'orientation' => $orientation,
                    'view_key' => $type->defaultViewKey(),
                    'options' => $normalizedOptions,
                    'is_default' => $isDefault,
                    'version' => 1,
                    'created_by' => (int) $actor->getAuthIdentifier(),
                    'updated_by' => (int) $actor->getAuthIdentifier(),
                ]);
            }

            if ($validatedUploads !== []) {
                $signatures = $normalizedOptions['signatures'];
                foreach ($validatedUploads as $index => $file) {
                    if (! isset($signatures[$index])) {
                        continue;
                    }

                    $stored = $this->fileStorage->store(
                        file: $file,
                        purpose: FilePurpose::Photo,
                        module: 'document',
                        attachable: $template,
                        collection: 'signature',
                        maxBytesOverride: (int) config('document.signature_max_bytes', 2 * 1024 * 1024),
                    );

                    $signatures[$index]['stored_file_uuid'] = $stored->uuid;
                }

                $normalizedOptions['signatures'] = $signatures;
                $template->options = $normalizedOptions;
                $template->save();
            }

            $this->audit->record(new AuditEntry(
                action: $existing !== null ? 'document.template.updated' : 'document.template.created',
                module: 'document',
                auditableType: 'document_template',
                auditableId: $template->id,
                auditableUuid: $template->uuid,
                oldValues: $oldValues,
                newValues: [
                    'document_type' => $template->document_type,
                    'name' => $template->name,
                    'locale_mode' => $template->locale_mode->value,
                    'paper_size' => $template->paper_size->value,
                    'orientation' => $template->orientation->value,
                    'is_default' => $template->is_default,
                    'version' => $template->version,
                ],
            ));

            return $template;
        });
    }

    private function assertPngSignature(UploadedFile $file): void
    {
        $realPath = $file->getRealPath();
        $ext = strtolower($file->getClientOriginalExtension());
        if ($realPath === false || ! is_file($realPath) || $ext !== 'png') {
            throw new DomainRuleViolation(
                errorCode: 'document.signature_must_be_png',
                translationKey: 'document::errors.signature_must_be_png',
            );
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = strtolower((string) $finfo->file($realPath));
        if ($mime !== 'image/png') {
            throw new DomainRuleViolation(
                errorCode: 'document.signature_must_be_png',
                translationKey: 'document::errors.signature_must_be_png',
            );
        }

        $maxBytes = (int) config('document.signature_max_bytes', 2 * 1024 * 1024);
        $size = $file->getSize();
        if (! is_int($size) || $size <= 0 || $size > $maxBytes) {
            throw new DomainRuleViolation(
                errorCode: 'core.file_too_large',
                translationKey: 'core::errors.file_too_large',
            );
        }
    }
}
