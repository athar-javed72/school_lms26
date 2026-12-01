<?php

declare(strict_types=1);

namespace Tests\Support;

use InvalidArgumentException;
use Normalizer;

final class PdfTextNormalizer
{
    private const BIDI_AND_BOM_PATTERN = '/\x{200E}|\x{200F}|[\x{202A}-\x{202E}]|[\x{2066}-\x{2069}]|\x{FEFF}/u';

    private const WHITESPACE_PATTERN = '/[\s\p{Z}]+/u';

    public static function normalize(string $text): string
    {
        $nfc = Normalizer::normalize($text, Normalizer::FORM_C);
        if ($nfc === false) {
            throw new InvalidArgumentException('Unable to normalize text to Unicode NFC.');
        }

        $withoutControls = preg_replace(self::BIDI_AND_BOM_PATTERN, '', $nfc);
        if ($withoutControls === null) {
            throw new InvalidArgumentException('Failed stripping bidi controls from PDF text.');
        }

        $withoutWhitespace = preg_replace(self::WHITESPACE_PATTERN, '', $withoutControls);
        if ($withoutWhitespace === null) {
            throw new InvalidArgumentException('Failed stripping whitespace from PDF text.');
        }

        return $withoutWhitespace;
    }
}
