<?php

declare(strict_types=1);

namespace Modules\ImportExport\Services;

use Modules\Core\Exceptions\DomainRuleViolation;
use ZipArchive;

/**
 * Hardens untrusted uploaded spreadsheets before PhpSpreadsheet parses them.
 * Rejects macros, external links/relationships, query connections, activeX,
 * XXE declarations, and zip bombs.
 */
final class SpreadsheetSecurityGuard
{
    private const MAX_ENTRIES = 500;

    private const MAX_COMPRESSION_RATIO = 100.0;

    public function assertSafe(string $path, string $extension): void
    {
        $ext = strtolower($extension);

        if (in_array($ext, ['xlsm', 'xltm', 'xlsb', 'xls'], true)) {
            throw new DomainRuleViolation(
                errorCode: 'import_export.unsupported_or_macro_file',
                translationKey: 'import_export::errors.macro_rejected',
            );
        }

        if (! is_file($path)) {
            throw new DomainRuleViolation(
                errorCode: 'import_export.file_missing',
                translationKey: 'import_export::errors.file_missing',
            );
        }

        if ($ext === 'xlsx') {
            $this->assertSafeXlsx($path);

            return;
        }

        if ($ext === 'csv') {
            $this->assertSafeCsv($path);

            return;
        }

        throw new DomainRuleViolation(
            errorCode: 'core.invalid_file_type',
            translationKey: 'core::errors.invalid_file_type',
        );
    }

    private function assertSafeXlsx(string $path): void
    {
        $zip = new ZipArchive;
        $opened = $zip->open($path, ZipArchive::RDONLY);
        if ($opened !== true) {
            throw new DomainRuleViolation(
                errorCode: 'import_export.invalid_spreadsheet',
                translationKey: 'import_export::errors.invalid_spreadsheet',
            );
        }

        $maxUncompressed = (int) config('import_export.max_xlsx_uncompressed_bytes', 50 * 1024 * 1024);

        try {
            if ($zip->numFiles <= 0 || $zip->numFiles > self::MAX_ENTRIES) {
                throw new DomainRuleViolation(
                    errorCode: 'import_export.invalid_spreadsheet',
                    translationKey: 'import_export::errors.invalid_spreadsheet',
                );
            }

            $totalUncompressed = 0;

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if ($stat === false) {
                    continue;
                }

                $name = str_replace('\\', '/', $stat['name']);
                $lower = strtolower($name);
                $size = max(0, (int) $stat['size']);
                $compSize = max(1, (int) $stat['comp_size']);

                $totalUncompressed += $size;
                if ($totalUncompressed > $maxUncompressed) {
                    throw new DomainRuleViolation(
                        errorCode: 'import_export.spreadsheet_too_large',
                        translationKey: 'import_export::errors.spreadsheet_too_large',
                    );
                }

                if ($size > 1024 * 1024 && ($size / $compSize) > self::MAX_COMPRESSION_RATIO) {
                    throw new DomainRuleViolation(
                        errorCode: 'import_export.invalid_spreadsheet',
                        translationKey: 'import_export::errors.invalid_spreadsheet',
                    );
                }

                if (str_contains($lower, 'vbaproject')
                    || str_contains($lower, 'vbadata')
                    || str_contains($lower, 'macrosheet')
                    || str_ends_with($lower, '.bin')) {
                    throw new DomainRuleViolation(
                        errorCode: 'import_export.macro_rejected',
                        translationKey: 'import_export::errors.macro_rejected',
                    );
                }

                if (str_contains($lower, 'externallinks/')
                    || str_contains($lower, 'connections.xml')
                    || str_contains($lower, 'querytables/')
                    || str_contains($lower, 'activex/')) {
                    throw new DomainRuleViolation(
                        errorCode: 'import_export.external_links_rejected',
                        translationKey: 'import_export::errors.external_links_rejected',
                    );
                }

                if (str_ends_with($lower, '.xml') || str_ends_with($lower, '.rels')) {
                    $xml = $zip->getFromIndex($i);
                    if ($xml === false) {
                        continue;
                    }

                    if (preg_match('/<!(?:DOCTYPE|ENTITY)\b/i', $xml) === 1) {
                        throw new DomainRuleViolation(
                            errorCode: 'import_export.invalid_spreadsheet',
                            translationKey: 'import_export::errors.invalid_spreadsheet',
                        );
                    }

                    if ($lower === '[content_types].xml' && stripos($xml, 'macroEnabled') !== false) {
                        throw new DomainRuleViolation(
                            errorCode: 'import_export.macro_rejected',
                            translationKey: 'import_export::errors.macro_rejected',
                        );
                    }

                    if (str_ends_with($lower, '.rels') && preg_match('/TargetMode\s*=\s*["\']External["\']/i', $xml) === 1) {
                        throw new DomainRuleViolation(
                            errorCode: 'import_export.external_links_rejected',
                            translationKey: 'import_export::errors.external_links_rejected',
                        );
                    }

                    if (str_contains($xml, 'externalLink')) {
                        throw new DomainRuleViolation(
                            errorCode: 'import_export.external_links_rejected',
                            translationKey: 'import_export::errors.external_links_rejected',
                        );
                    }
                }
            }
        } finally {
            $zip->close();
        }
    }

    private function assertSafeCsv(string $path): void
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new DomainRuleViolation(
                errorCode: 'import_export.invalid_spreadsheet',
                translationKey: 'import_export::errors.invalid_spreadsheet',
            );
        }

        try {
            $sample = fread($handle, 4096);
            if (is_string($sample) && str_contains($sample, "\0")) {
                throw new DomainRuleViolation(
                    errorCode: 'import_export.invalid_spreadsheet',
                    translationKey: 'import_export::errors.invalid_spreadsheet',
                );
            }
        } finally {
            fclose($handle);
        }
    }
}
