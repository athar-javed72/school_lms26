<?php

declare(strict_types=1);

namespace Modules\Document\Services;

use Modules\Core\Tenancy\Tenancy;
use Modules\Document\Contracts\DocumentType;
use Modules\Document\Models\DocumentTemplate;

final class DocumentTemplateResolver
{
    public function resolve(DocumentType $type, ?int $institutionId = null): ?DocumentTemplate
    {
        Tenancy::current()->requireOrganization();

        if ($institutionId !== null) {
            /** @var DocumentTemplate|null $institutionDefault */
            $institutionDefault = DocumentTemplate::query()
                ->where('document_type', $type->key())
                ->where('institution_id', $institutionId)
                ->where('is_default', true)
                ->first();

            if ($institutionDefault !== null) {
                return $institutionDefault;
            }

            /** @var DocumentTemplate|null $institutionAny */
            $institutionAny = DocumentTemplate::query()
                ->where('document_type', $type->key())
                ->where('institution_id', $institutionId)
                ->orderByDesc('id')
                ->first();

            if ($institutionAny !== null) {
                return $institutionAny;
            }
        }

        /** @var DocumentTemplate|null $orgDefault */
        $orgDefault = DocumentTemplate::query()
            ->where('document_type', $type->key())
            ->whereNull('institution_id')
            ->where('is_default', true)
            ->first();

        if ($orgDefault !== null) {
            return $orgDefault;
        }

        /** @var DocumentTemplate|null $orgAny */
        $orgAny = DocumentTemplate::query()
            ->where('document_type', $type->key())
            ->whereNull('institution_id')
            ->orderByDesc('id')
            ->first();

        return $orgAny;
    }

    /**
     * Normalized template options JSON shape per D09 9.19.
     *
     * @param  array<string, mixed>  $raw
     * @return array{
     *     header: array{
     *         show_logo: bool,
     *         show_address: bool,
     *         show_phone: bool,
     *         use_brand_color: bool,
     *         subtitle_en: string|null,
     *         subtitle_ur: string|null
     *     },
     *     footer: array{
     *         show_printed_by: bool,
     *         show_printed_at: bool,
     *         show_qr: bool,
     *         note_en: string|null,
     *         note_ur: string|null
     *     },
     *     signatures: list<array{label_en: string, label_ur: string|null, stored_file_uuid: string|null}>,
     *     fields_shown: array<string, bool>
     * }
     */
    public function normalizeOptions(array $raw, ?DocumentType $type = null): array
    {
        $header = is_array($raw['header'] ?? null) ? $raw['header'] : [];
        $footer = is_array($raw['footer'] ?? null) ? $raw['footer'] : [];
        $rawSignatures = is_array($raw['signatures'] ?? null) ? $raw['signatures'] : [];
        $rawFields = is_array($raw['fields_shown'] ?? null) ? $raw['fields_shown'] : [];

        $signatures = [];
        foreach ($rawSignatures as $sig) {
            if (! is_array($sig)) {
                continue;
            }
            $labelEn = trim((string) ($sig['label_en'] ?? ''));
            if ($labelEn === '') {
                continue;
            }
            $labelUr = isset($sig['label_ur']) && is_string($sig['label_ur']) && trim($sig['label_ur']) !== ''
                ? trim($sig['label_ur'])
                : null;
            $fileUuid = isset($sig['stored_file_uuid']) && is_string($sig['stored_file_uuid']) && trim($sig['stored_file_uuid']) !== ''
                ? trim($sig['stored_file_uuid'])
                : null;

            $signatures[] = [
                'label_en' => $labelEn,
                'label_ur' => $labelUr,
                'stored_file_uuid' => $fileUuid,
            ];
        }

        $fieldsShown = [];
        if ($type !== null) {
            foreach (array_keys($type->availableFields()) as $fieldKey) {
                $fieldsShown[$fieldKey] = array_key_exists($fieldKey, $rawFields)
                    ? (bool) $rawFields[$fieldKey]
                    : true;
            }
        } else {
            foreach ($rawFields as $fieldKey => $enabled) {
                if (is_string($fieldKey)) {
                    $fieldsShown[$fieldKey] = (bool) $enabled;
                }
            }
        }

        return [
            'header' => [
                'show_logo' => array_key_exists('show_logo', $header) ? (bool) $header['show_logo'] : true,
                'show_address' => array_key_exists('show_address', $header) ? (bool) $header['show_address'] : true,
                'show_phone' => array_key_exists('show_phone', $header) ? (bool) $header['show_phone'] : true,
                'use_brand_color' => (bool) ($header['use_brand_color'] ?? false),
                'subtitle_en' => $this->nullableString($header['subtitle_en'] ?? null),
                'subtitle_ur' => $this->nullableString($header['subtitle_ur'] ?? null),
            ],
            'footer' => [
                'show_printed_by' => array_key_exists('show_printed_by', $footer) ? (bool) $footer['show_printed_by'] : true,
                'show_printed_at' => array_key_exists('show_printed_at', $footer) ? (bool) $footer['show_printed_at'] : true,
                'show_qr' => array_key_exists('show_qr', $footer) ? (bool) $footer['show_qr'] : true,
                'note_en' => $this->nullableString($footer['note_en'] ?? null),
                'note_ur' => $this->nullableString($footer['note_ur'] ?? null),
            ],
            'signatures' => $signatures,
            'fields_shown' => $fieldsShown,
        ];
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
