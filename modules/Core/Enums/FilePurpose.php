<?php

declare(strict_types=1);

namespace Modules\Core\Enums;

enum FilePurpose: string
{
    case Photo = 'photo';
    case Document = 'document';
    case Attachment = 'attachment';
    case Export = 'export';
    case Import = 'import';
    case GeneratedPdf = 'generated_pdf';

    public function label(): string
    {
        return __("core::enums.file_purpose.{$this->value}");
    }

    /**
     * @return list<string>
     */
    public function allowedExtensions(): array
    {
        return match ($this) {
            self::Photo => ['jpg', 'jpeg', 'png', 'webp'],
            self::Document => ['pdf', 'jpg', 'jpeg', 'png'],
            self::Import => ['xlsx', 'csv'],
            self::Attachment => ['pdf', 'jpg', 'jpeg', 'png', 'docx', 'xlsx'],
            self::Export => ['xlsx', 'csv', 'pdf'],
            self::GeneratedPdf => ['pdf'],
        };
    }

    /**
     * @return list<string>
     */
    public function allowedMimesForExtension(string $extension): array
    {
        return match (strtolower($extension)) {
            'jpg', 'jpeg' => ['image/jpeg'],
            'png' => ['image/png'],
            'webp' => ['image/webp'],
            'pdf' => ['application/pdf'],
            'docx' => [
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/zip',
            ],
            'xlsx' => [
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/zip',
            ],
            'csv' => ['text/csv', 'text/plain', 'application/csv'],
            default => [],
        };
    }

    public function defaultCollection(): string
    {
        return match ($this) {
            self::Photo => 'photo',
            self::Document, self::GeneratedPdf => 'documents',
            default => 'attachments',
        };
    }
}
