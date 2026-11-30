<?php

declare(strict_types=1);

/**
 * Parse `--color-*` declarations from a CSS block.
 *
 * @return array<string, string>
 */
function parseColorTokens(string $cssBlock): array
{
    $tokens = [];

    if (preg_match_all('/(--color-[a-z0-9-]+)\s*:\s*([^;]+);/i', $cssBlock, $matches, PREG_SET_ORDER) > 0) {
        foreach ($matches as $match) {
            $tokens[strtolower($match[1])] = trim($match[2]);
        }
    }

    return $tokens;
}

/**
 * Compute WCAG 2.2 relative luminance for a 6-digit HEX colour.
 */
function relativeLuminance(string $hex): float
{
    $clean = ltrim($hex, '#');
    expect(strlen($clean))->toBe(6, "Expected 6-digit hex colour, got [{$hex}].");

    $channels = [
        hexdec(substr($clean, 0, 2)) / 255.0,
        hexdec(substr($clean, 2, 2)) / 255.0,
        hexdec(substr($clean, 4, 2)) / 255.0,
    ];

    $linear = array_map(static function (float $c): float {
        return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
    }, $channels);

    return (0.2126 * $linear[0]) + (0.7152 * $linear[1]) + (0.0722 * $linear[2]);
}

function contrastRatio(string $hexA, string $hexB): float
{
    $l1 = relativeLuminance($hexA);
    $l2 = relativeLuminance($hexB);

    $lighter = max($l1, $l2);
    $darker = min($l1, $l2);

    return ($lighter + 0.05) / ($darker + 0.05);
}

it('defines all D09 role tokens and meets WCAG contrast thresholds for light, dark, and navigation pairs', function (): void {
    $css = file_get_contents(dirname(__DIR__, 3).'/resources/css/tokens.css');
    expect($css)->not->toBeFalse();

    // DEC-139 palette reset check
    expect($css)->toContain('--color-*: initial;');

    preg_match('/@theme\s*\{(.*?)\n\}/s', $css, $themeMatch);
    preg_match('/\[data-theme="dark"\]\s*\{(.*?)\n\}/s', $css, $darkMatch);

    expect($themeMatch)->not->toBeEmpty()
        ->and($darkMatch)->not->toBeEmpty();

    $light = parseColorTokens($themeMatch[1]);
    $darkOverrides = parseColorTokens($darkMatch[1]);
    $dark = array_merge($light, $darkOverrides);

    $requiredTokens = [
        '--color-canvas',
        '--color-surface',
        '--color-surface-muted',
        '--color-surface-raised',
        '--color-border',
        '--color-border-strong',
        '--color-ink',
        '--color-ink-muted',
        '--color-ink-subtle',
        '--color-ink-disabled',
        '--color-ink-inverse',
        '--color-focus',
        '--color-selection',
        '--color-overlay',
        '--color-nav-bg',
        '--color-nav-ink',
        '--color-nav-ink-muted',
        '--color-nav-active-bg',
        '--color-nav-indicator',
        '--color-platform-bar',
    ];

    $roles = ['primary', 'secondary', 'accent', 'success', 'warning', 'danger', 'info'];
    foreach ($roles as $role) {
        $requiredTokens[] = "--color-{$role}";
        $requiredTokens[] = "--color-{$role}-strong";
        $requiredTokens[] = "--color-{$role}-text";
        $requiredTokens[] = "--color-{$role}-tint";
        $requiredTokens[] = "--color-{$role}-on-tint";
        $requiredTokens[] = "--color-{$role}-border";
    }

    foreach ($requiredTokens as $token) {
        expect($light)->toHaveKey($token);
    }

    // Light surfaces & text
    expect(contrastRatio($light['--color-ink'], $light['--color-surface']))->toBeGreaterThanOrEqual(4.5)
        ->and(contrastRatio($light['--color-ink'], $light['--color-canvas']))->toBeGreaterThanOrEqual(4.5)
        ->and(contrastRatio($light['--color-ink'], $light['--color-selection']))->toBeGreaterThanOrEqual(4.5)
        ->and(contrastRatio($light['--color-ink-muted'], $light['--color-surface']))->toBeGreaterThanOrEqual(4.5)
        ->and(contrastRatio($light['--color-ink-muted'], $light['--color-canvas']))->toBeGreaterThanOrEqual(4.5)
        ->and(contrastRatio($light['--color-ink-muted'], $light['--color-surface-muted']))->toBeGreaterThanOrEqual(4.5)
        ->and(contrastRatio($light['--color-ink-subtle'], $light['--color-surface']))->toBeGreaterThanOrEqual(4.5)
        ->and(contrastRatio($light['--color-border-strong'], $light['--color-surface']))->toBeGreaterThanOrEqual(3.0)
        ->and(contrastRatio($light['--color-focus'], $light['--color-surface']))->toBeGreaterThanOrEqual(3.0)
        ->and(contrastRatio($light['--color-focus'], $light['--color-canvas']))->toBeGreaterThanOrEqual(3.0);

    // Dark surfaces & text
    expect(contrastRatio($dark['--color-ink'], $dark['--color-surface']))->toBeGreaterThanOrEqual(4.5)
        ->and(contrastRatio($dark['--color-ink'], $dark['--color-canvas']))->toBeGreaterThanOrEqual(4.5)
        ->and(contrastRatio($dark['--color-ink-muted'], $dark['--color-surface']))->toBeGreaterThanOrEqual(4.5)
        ->and(contrastRatio($dark['--color-ink-muted'], $dark['--color-surface-muted']))->toBeGreaterThanOrEqual(4.5)
        ->and(contrastRatio($dark['--color-ink-subtle'], $dark['--color-surface']))->toBeGreaterThanOrEqual(4.5)
        ->and(contrastRatio($dark['--color-border-strong'], $dark['--color-surface']))->toBeGreaterThanOrEqual(3.0)
        ->and(contrastRatio($dark['--color-focus'], $dark['--color-surface']))->toBeGreaterThanOrEqual(3.0);

    // Every role in light & dark
    foreach ($roles as $role) {
        expect(contrastRatio('#FFFFFF', $light["--color-{$role}"]))
            ->toBeGreaterThanOrEqual(4.5, "Light white on {$role}")
            ->and(contrastRatio($light["--color-{$role}-text"], $light['--color-surface']))
            ->toBeGreaterThanOrEqual(4.5, "Light {$role}-text on white")
            ->and(contrastRatio($light["--color-{$role}-text"], $light['--color-canvas']))
            ->toBeGreaterThanOrEqual(4.5, "Light {$role}-text on canvas")
            ->and(contrastRatio($light["--color-{$role}-on-tint"], $light["--color-{$role}-tint"]))
            ->toBeGreaterThanOrEqual(4.5, "Light {$role}-on-tint on {$role}-tint")
            ->and(contrastRatio($dark["--color-{$role}-text"], $dark['--color-surface']))
            ->toBeGreaterThanOrEqual(4.5, "Dark {$role}-text on dark surface")
            ->and(contrastRatio($dark["--color-{$role}-on-tint"], $dark["--color-{$role}-tint"]))
            ->toBeGreaterThanOrEqual(4.5, "Dark {$role}-on-tint on dark {$role}-tint");
    }

    // Navigation pairs (light and dark nav-bg)
    foreach (['light' => $light, 'dark' => $dark] as $mode => $tokens) {
        expect(contrastRatio($tokens['--color-nav-ink'], $tokens['--color-nav-bg']))
            ->toBeGreaterThanOrEqual(4.5, "{$mode} nav-ink on nav-bg")
            ->and(contrastRatio($tokens['--color-nav-ink-muted'], $tokens['--color-nav-bg']))
            ->toBeGreaterThanOrEqual(4.5, "{$mode} nav-ink-muted on nav-bg")
            ->and(contrastRatio('#FFFFFF', $tokens['--color-nav-active-bg']))
            ->toBeGreaterThanOrEqual(4.5, "{$mode} white on nav-active-bg")
            ->and(contrastRatio($tokens['--color-nav-indicator'], $tokens['--color-nav-bg']))
            ->toBeGreaterThanOrEqual(3.0, "{$mode} nav-indicator on nav-bg");
    }
});
