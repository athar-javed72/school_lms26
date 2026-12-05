<?php

declare(strict_types=1);

namespace Modules\Settings\Services;

use Modules\Settings\Data\AccentScale;

final class BrandingService
{
    private const DANGER = '#CB242D';

    private const NAV_BG = '#283E5D';

    private const INK = '#23272B';

    private const WHITE = '#FFFFFF';

    /**
     * Fixed OKLCH lightness targets for steps 50 through 950 (D09 9.20).
     *
     * @var array<int, float>
     */
    private const LIGHTNESS = [
        50 => 0.978,
        100 => 0.952,
        200 => 0.902,
        300 => 0.832,
        400 => 0.745,
        500 => 0.655,
        600 => 0.545,
        700 => 0.495,
        800 => 0.425,
        900 => 0.360,
        950 => 0.270,
    ];

    /**
     * Chroma is reduced toward the light and dark ends of the scale.
     *
     * @var array<int, float>
     */
    private const CHROMA_SCALE = [
        50 => 0.22,
        100 => 0.34,
        200 => 0.52,
        300 => 0.72,
        400 => 0.88,
        500 => 1.00,
        600 => 1.00,
        700 => 0.92,
        800 => 0.78,
        900 => 0.62,
        950 => 0.46,
    ];

    public function __construct(
        private readonly OklchColor $color,
    ) {}

    public function generate(string $brandHex): AccentScale
    {
        $brand = $this->normalizeHex($brandHex);
        [$lightness, $chroma, $hue] = $this->color->hexToOklch($brand);
        unset($lightness);

        $steps = [];
        foreach (self::LIGHTNESS as $step => $target) {
            $requested = $chroma * self::CHROMA_SCALE[$step];
            $fitted = $this->color->maxChroma($target, $hue, $requested);
            $steps[$step] = $this->color->oklchToHex($target, $fitted, $hue);
        }

        $steps = $this->applyGates($steps, $hue);
        $gates = $this->gateValues($steps);
        [$dangerL, $dangerC, $dangerH] = $this->color->hexToOklch(self::DANGER);
        unset($dangerL, $dangerC);

        return new AccentScale(
            brand: $brand,
            steps: $steps,
            gates: $gates,
            hueWarning: $this->color->hueDistance($hue, $dangerH) <= 20,
            hue: $hue,
        );
    }

    public function css(AccentScale $scale): string
    {
        $lines = [':root {'];
        foreach ($scale->steps as $step => $hex) {
            $lines[] = "  --color-accent-{$step}: {$hex};";
        }
        $lines[] = "  --color-accent: {$scale->step(600)};";
        $lines[] = "  --color-accent-strong: {$scale->step(700)};";
        $lines[] = "  --color-accent-text: {$scale->step(700)};";
        $lines[] = "  --color-accent-tint: {$scale->step(50)};";
        $lines[] = "  --color-accent-on-tint: {$scale->step(800)};";
        $lines[] = "  --color-accent-border: {$scale->step(200)};";
        $lines[] = "  --color-nav-indicator: {$scale->step(400)};";
        $lines[] = '}';

        return implode("\n", $lines);
    }

    /**
     * @param  array<int, string>  $steps
     * @return array<int, string>
     */
    private function applyGates(array $steps, float $hue): array
    {
        $steps[600] = $this->adjustUntil(
            $steps[600],
            $hue,
            darker: true,
            passes: fn (string $hex): bool => $this->color->contrast(self::WHITE, $hex) >= 4.5,
        );
        $steps[700] = $this->adjustUntil(
            $steps[700],
            $hue,
            darker: true,
            passes: fn (string $hex): bool => $this->color->contrast($hex, self::WHITE) >= 4.5,
        );
        $steps[400] = $this->adjustUntil(
            $steps[400],
            $hue,
            darker: false,
            passes: fn (string $hex): bool => $this->color->contrast($hex, self::NAV_BG) >= 3.0,
        );
        $steps[50] = $this->adjustUntil(
            $steps[50],
            $hue,
            darker: false,
            passes: fn (string $hex): bool => $this->color->contrast(self::INK, $hex) >= 12.0,
        );

        return $steps;
    }

    /**
     * @param  callable(string): bool  $passes
     */
    private function adjustUntil(string $hex, float $hue, bool $darker, callable $passes): string
    {
        if ($passes($hex)) {
            return $hex;
        }

        [$lightness, $chroma] = $this->color->hexToOklch($hex);
        $direction = $darker ? -0.01 : 0.01;

        for ($i = 0; $i < 60; $i++) {
            $lightness = max(0.05, min(0.99, $lightness + $direction));
            $fitted = $this->color->maxChroma($lightness, $hue, $chroma);
            $hex = $this->color->oklchToHex($lightness, $fitted, $hue);
            if ($passes($hex)) {
                return $hex;
            }
        }

        return $hex;
    }

    /**
     * @param  array<int, string>  $steps
     * @return array<string, float>
     */
    private function gateValues(array $steps): array
    {
        return [
            'g1' => round($this->color->contrast(self::WHITE, $steps[600]), 2),
            'g2' => round($this->color->contrast($steps[700], self::WHITE), 2),
            'g3' => round($this->color->contrast($steps[400], self::NAV_BG), 2),
            'g4' => round($this->color->contrast(self::INK, $steps[50]), 2),
        ];
    }

    private function normalizeHex(string $hex): string
    {
        $normalized = strtoupper(ltrim(trim($hex), '#'));

        return '#'.$normalized;
    }
}
