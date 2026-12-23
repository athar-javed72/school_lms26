<?php

declare(strict_types=1);

namespace Modules\Notification\Services;

/**
 * SMS segment arithmetic: GSM-7 160/153 per part, Unicode (UCS-2) 70/67 per part.
 * Any character outside the GSM 03.38 basic and extension tables (e.g. Urdu) forces Unicode.
 */
final class SmsSegmentCounter
{
    public const GSM_SINGLE = 160;

    public const GSM_MULTI = 153;

    public const UNICODE_SINGLE = 70;

    public const UNICODE_MULTI = 67;

    private const GSM_BASIC = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?"
        .'¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà';

    private const GSM_EXTENSION = "^{}\\[~]|€\f";

    /** @var array<int|string, true>|null */
    private static ?array $basic = null;

    /** @var array<int|string, true>|null */
    private static ?array $extension = null;

    /**
     * @return array{segments: int, charset: 'gsm7'|'unicode', length: int, per_part: int}
     */
    public function count(string $text): array
    {
        $unicode = $this->isUnicode($text);
        $length = $unicode ? $this->ucs2Length($text) : $this->gsmLength($text);

        if ($unicode) {
            $single = self::UNICODE_SINGLE;
            $multi = self::UNICODE_MULTI;
        } else {
            $single = self::GSM_SINGLE;
            $multi = self::GSM_MULTI;
        }

        if ($length === 0) {
            $segments = 0;
            $perPart = $single;
        } elseif ($length <= $single) {
            $segments = 1;
            $perPart = $single;
        } else {
            $segments = (int) ceil($length / $multi);
            $perPart = $multi;
        }

        return [
            'segments' => $segments,
            'charset' => $unicode ? 'unicode' : 'gsm7',
            'length' => $length,
            'per_part' => $perPart,
        ];
    }

    public function segments(string $text): int
    {
        return $this->count($text)['segments'];
    }

    public function isUnicode(string $text): bool
    {
        [$basic, $extension] = self::tables();

        foreach (mb_str_split($text) as $char) {
            if (! isset($basic[$char]) && ! isset($extension[$char])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Septet count: extension characters take an escape plus the character.
     */
    private function gsmLength(string $text): int
    {
        [, $extension] = self::tables();
        $length = 0;

        foreach (mb_str_split($text) as $char) {
            $length += isset($extension[$char]) ? 2 : 1;
        }

        return $length;
    }

    /**
     * UTF-16 code units: characters outside the BMP (emoji) take two.
     */
    private function ucs2Length(string $text): int
    {
        $converted = mb_convert_encoding($text, 'UTF-16BE', 'UTF-8');

        return intdiv(strlen($converted), 2);
    }

    /**
     * @return array{0: array<int|string, true>, 1: array<int|string, true>}
     */
    private static function tables(): array
    {
        if (self::$basic === null || self::$extension === null) {
            self::$basic = array_fill_keys(mb_str_split(self::GSM_BASIC), true);
            self::$extension = array_fill_keys(mb_str_split(self::GSM_EXTENSION), true);
        }

        return [self::$basic, self::$extension];
    }
}
