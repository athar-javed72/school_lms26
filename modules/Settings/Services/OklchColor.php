<?php

declare(strict_types=1);

namespace Modules\Settings\Services;

/**
 * sRGB, OKLab and OKLCH conversions plus WCAG contrast.
 * Coefficients follow Björn Ottosson's OKLab (the CSS Color 4 matrices).
 */
final class OklchColor
{
    /**
     * @return array{0: float, 1: float, 2: float}
     */
    public function hexToOklch(string $hex): array
    {
        [$r, $g, $b] = $this->hexToSrgb($hex);
        [$l, $a, $b2] = $this->linearSrgbToOklab($this->linearize($r), $this->linearize($g), $this->linearize($b));
        $chroma = sqrt(($a * $a) + ($b2 * $b2));
        $hue = rad2deg(atan2($b2, $a));
        if ($hue < 0) {
            $hue += 360;
        }

        return [$l, $chroma, $hue];
    }

    public function oklchToHex(float $lightness, float $chroma, float $hue): string
    {
        [$r, $g, $b] = $this->oklchToSrgb($lightness, $chroma, $hue);

        return $this->srgbToHex($r, $g, $b);
    }

    public function inGamut(float $lightness, float $chroma, float $hue): bool
    {
        [$r, $g, $b] = $this->oklchToSrgb($lightness, $chroma, $hue);

        return $r >= -0.0001 && $r <= 1.0001
            && $g >= -0.0001 && $g <= 1.0001
            && $b >= -0.0001 && $b <= 1.0001;
    }

    public function maxChroma(float $lightness, float $hue, float $requested): float
    {
        if ($requested <= 0) {
            return 0.0;
        }

        if ($this->inGamut($lightness, $requested, $hue)) {
            return $requested;
        }

        $low = 0.0;
        $high = $requested;
        for ($i = 0; $i < 24; $i++) {
            $mid = ($low + $high) / 2;
            if ($this->inGamut($lightness, $mid, $hue)) {
                $low = $mid;
            } else {
                $high = $mid;
            }
        }

        return $low;
    }

    public function contrast(string $foreground, string $background): float
    {
        $fg = $this->relativeLuminance($foreground);
        $bg = $this->relativeLuminance($background);
        $lighter = max($fg, $bg);
        $darker = min($fg, $bg);

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    public function hueDistance(float $a, float $b): float
    {
        $delta = abs($a - $b);
        if ($delta > 180) {
            $delta = 360 - $delta;
        }

        return $delta;
    }

    /**
     * @return array{0: float, 1: float, 2: float}
     */
    private function hexToSrgb(string $hex): array
    {
        $normalized = ltrim($hex, '#');
        if (strlen($normalized) !== 6 || preg_match('/^[0-9A-Fa-f]{6}$/', $normalized) !== 1) {
            return [0.0, 0.0, 0.0];
        }

        return [
            hexdec(substr($normalized, 0, 2)) / 255,
            hexdec(substr($normalized, 2, 2)) / 255,
            hexdec(substr($normalized, 4, 2)) / 255,
        ];
    }

    private function srgbToHex(float $r, float $g, float $b): string
    {
        $channel = static function (float $value): string {
            $clamped = max(0.0, min(1.0, $value));

            return str_pad(dechex((int) round($clamped * 255)), 2, '0', STR_PAD_LEFT);
        };

        return '#'.strtoupper($channel($r).$channel($g).$channel($b));
    }

    private function relativeLuminance(string $hex): float
    {
        [$r, $g, $b] = $this->hexToSrgb($hex);

        return (0.2126 * $this->linearize($r))
            + (0.7152 * $this->linearize($g))
            + (0.0722 * $this->linearize($b));
    }

    private function linearize(float $channel): float
    {
        if ($channel <= 0.04045) {
            return $channel / 12.92;
        }

        return (($channel + 0.055) / 1.055) ** 2.4;
    }

    private function delinearize(float $channel): float
    {
        if ($channel <= 0.0031308) {
            return 12.92 * $channel;
        }

        return (1.055 * ($channel ** (1 / 2.4))) - 0.055;
    }

    /**
     * @return array{0: float, 1: float, 2: float}
     */
    private function linearSrgbToOklab(float $r, float $g, float $b): array
    {
        $l = (0.4122214708 * $r) + (0.5363325363 * $g) + (0.0514459929 * $b);
        $m = (0.2119034982 * $r) + (0.6806995451 * $g) + (0.1073969566 * $b);
        $s = (0.0883024619 * $r) + (0.2817188376 * $g) + (0.6299787005 * $b);

        $lRoot = $l > 0 ? $l ** (1 / 3) : 0.0;
        $mRoot = $m > 0 ? $m ** (1 / 3) : 0.0;
        $sRoot = $s > 0 ? $s ** (1 / 3) : 0.0;

        return [
            (0.2104542553 * $lRoot) + (0.7936177850 * $mRoot) - (0.0040720468 * $sRoot),
            (1.9779984951 * $lRoot) - (2.4285922050 * $mRoot) + (0.4505937099 * $sRoot),
            (0.0259040371 * $lRoot) + (0.7827717662 * $mRoot) - (0.8086757660 * $sRoot),
        ];
    }

    /**
     * @return array{0: float, 1: float, 2: float}
     */
    private function oklchToSrgb(float $lightness, float $chroma, float $hue): array
    {
        $hueRadians = deg2rad($hue);
        $a = $chroma * cos($hueRadians);
        $b = $chroma * sin($hueRadians);

        $lRoot = $lightness + (0.3963377774 * $a) + (0.2158037573 * $b);
        $mRoot = $lightness - (0.1055613458 * $a) - (0.0638541728 * $b);
        $sRoot = $lightness - (0.0894841775 * $a) - (1.2914855480 * $b);

        $l = $lRoot ** 3;
        $m = $mRoot ** 3;
        $s = $sRoot ** 3;

        $linearR = (+4.0767416621 * $l) - (3.3077115913 * $m) + (0.2309699292 * $s);
        $linearG = (-1.2684380046 * $l) + (2.6097574011 * $m) - (0.3413193965 * $s);
        $linearB = (-0.0041960863 * $l) - (0.7034186147 * $m) + (1.7076147010 * $s);

        return [
            $this->delinearize($linearR),
            $this->delinearize($linearG),
            $this->delinearize($linearB),
        ];
    }
}
