<?php

declare(strict_types=1);

namespace Modules\Document\Support;

/**
 * Dependency-free PDF page counter used to verify single-conversion chunk renders
 * without requiring external binaries such as poppler-utils in production containers.
 */
final class PdfPageCounter
{
    /**
     * Return the PDF page count when it can be determined reliably, or null otherwise.
     */
    public static function count(string $pdfBytes): ?int
    {
        if (! str_starts_with($pdfBytes, '%PDF-')) {
            return null;
        }

        // Follow the last /Root reference (handles incremental updates) -> /Pages -> /Count.
        if (preg_match_all('/\/Root\s+(\d+)\s+(\d+)\s+R\b/', $pdfBytes, $rootMatches) > 0) {
            $lastIndex = count($rootMatches[1]) - 1;
            $rootObj = (int) $rootMatches[1][$lastIndex];
            $rootGen = (int) $rootMatches[2][$lastIndex];

            $objects = null;
            $rootDict = self::findObjectBody($pdfBytes, $rootObj, $rootGen, $objects);
            if ($rootDict !== null && preg_match('/\/Pages\s+(\d+)\s+(\d+)\s+R\b/', $rootDict, $pagesRef) === 1) {
                $pagesObj = (int) $pagesRef[1];
                $pagesGen = (int) $pagesRef[2];
                $pagesDict = self::findObjectBody($pdfBytes, $pagesObj, $pagesGen, $objects);

                if ($pagesDict !== null && preg_match('/\/Count\s+(\d+)\b/', $pagesDict, $countMatch) === 1) {
                    $count = (int) $countMatch[1];

                    return $count > 0 ? $count : null;
                }
            }
        }

        // Fallback only when a single unambiguous /Type /Pages dictionary carries /Count.
        if (preg_match_all('/\/Type\s*\/Pages\b[^>]*/s', $pdfBytes, $pagesMatches) === 1) {
            if (preg_match('/\/Count\s+(\d+)\b/', $pagesMatches[0][0], $countMatch) === 1) {
                $count = (int) $countMatch[1];

                return $count > 0 ? $count : null;
            }
        }

        return null;
    }

    /**
     * @param  array<int, string>|null  $objStmCache
     */
    private static function findObjectBody(string $pdfBytes, int $objNum, int $genNum, ?array &$objStmCache): ?string
    {
        $pattern = '/(?<!\d)'.$objNum.'\s+'.$genNum.'\s+obj\b(.*?)endobj\b/s';
        if (preg_match_all($pattern, $pdfBytes, $matches) > 0) {
            $last = end($matches[1]);

            return is_string($last) ? $last : null;
        }

        if ($objStmCache === null) {
            $objStmCache = self::extractCompressedObjects($pdfBytes);
        }

        return $objStmCache[$objNum] ?? null;
    }

    /**
     * Decompress PDF 1.5+ /ObjStm FlateDecode object streams on demand.
     *
     * @return array<int, string>
     */
    private static function extractCompressedObjects(string $pdfBytes): array
    {
        $objects = [];

        if (preg_match_all('/<<([^>]*\/Type\s*\/ObjStm\b[^>]*)>>\s*stream\r?\n(.*?)\r?\n?endstream/s', $pdfBytes, $streams, PREG_SET_ORDER) < 1) {
            return $objects;
        }

        foreach ($streams as $stream) {
            $dict = $stream[1];
            if (preg_match('/\/N\s+(\d+)\b/', $dict, $nMatch) !== 1) {
                continue;
            }
            if (preg_match('/\/First\s+(\d+)\b/', $dict, $firstMatch) !== 1) {
                continue;
            }

            $raw = $stream[2];
            $decoded = str_contains($dict, '/FlateDecode')
                ? @gzuncompress($raw)
                : $raw;

            if (! is_string($decoded)) {
                continue;
            }

            $count = (int) $nMatch[1];
            $first = (int) $firstMatch[1];
            $header = substr($decoded, 0, $first);
            $tokens = preg_split('/\s+/', trim($header)) ?: [];

            if (count($tokens) < $count * 2) {
                continue;
            }

            for ($i = 0; $i < $count; $i++) {
                $id = (int) $tokens[$i * 2];
                $offset = (int) $tokens[$i * 2 + 1];
                $start = $first + $offset;
                $end = ($i + 1 < $count)
                    ? $first + (int) $tokens[($i + 1) * 2 + 1]
                    : strlen($decoded);

                if ($start >= 0 && $end >= $start && $end <= strlen($decoded)) {
                    $objects[$id] = substr($decoded, $start, $end - $start);
                }
            }
        }

        return $objects;
    }
}
