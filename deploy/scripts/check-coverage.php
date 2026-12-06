<?php

declare(strict_types=1);

/**
 * Coverage gate for D12 12.23 / Master section 16.
 *
 * Usage: php deploy/scripts/check-coverage.php coverage-php-8.4.xml
 *
 * Fails when:
 * - overall (app + modules) statements are below 85%
 * - modules/Core/Tenancy, modules/Identity, modules/Core/Money, or modules/Approval
 *   are below 95% (areas with fewer than 50 statements are skipped with a notice)
 * - overall drops more than 1 point versus docs/agent/coverage-baseline.json
 */
final class CoverageGate
{
    private const OVERALL_TARGET = 85.0;

    private const AREA_TARGET = 95.0;

    private const REGRESSION_POINTS = 1.0;

    private const MIN_STATEMENTS = 50;

    /** @var list<string> */
    private const AREA_PREFIXES = [
        'modules/Core/Tenancy',
        'modules/Identity',
        'modules/Core/Money',
        'modules/Approval',
    ];

    /** @var list<string> */
    private const EXCLUDE_FRAGMENTS = [
        '/resources/',
        '\\resources\\',
        '/lang/',
        '\\lang\\',
        '/Database/Migrations/',
        '\\Database\\Migrations\\',
        '/routes/',
        '\\routes\\',
        '/config/',
        '\\config\\',
    ];

    public static function main(array $argv): int
    {
        $cloverPath = $argv[1] ?? '';
        $baselinePath = $argv[2] ?? dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'docs'.DIRECTORY_SEPARATOR.'agent'.DIRECTORY_SEPARATOR.'coverage-baseline.json';
        $writeBaseline = in_array('--write-baseline', $argv, true);

        if ($cloverPath === '' || ! is_file($cloverPath)) {
            fwrite(STDERR, "Coverage clover file not found: {$cloverPath}\n");

            return 1;
        }

        $totals = self::summarize(self::loadClover($cloverPath));
        self::printTable($totals);

        $failures = [];

        $overall = $totals['overall'];
        if ($overall['pct'] < self::OVERALL_TARGET) {
            $failures[] = sprintf(
                'Overall coverage %.2f%% is below %.2f%% (%d/%d statements).',
                $overall['pct'],
                self::OVERALL_TARGET,
                $overall['covered'],
                $overall['statements'],
            );
        }

        foreach (self::AREA_PREFIXES as $area) {
            $stats = $totals['areas'][$area] ?? ['statements' => 0, 'covered' => 0, 'pct' => 0.0];
            if ($stats['statements'] < self::MIN_STATEMENTS) {
                echo "SKIP {$area}: fewer than ".self::MIN_STATEMENTS." statements ({$stats['statements']}).\n";

                continue;
            }

            if ($stats['pct'] < self::AREA_TARGET) {
                $failures[] = sprintf(
                    '%s coverage %.2f%% is below %.2f%% (%d/%d statements).',
                    $area,
                    $stats['pct'],
                    self::AREA_TARGET,
                    $stats['covered'],
                    $stats['statements'],
                );
            }
        }

        $baseline = self::loadBaseline($baselinePath);
        if ($baseline !== null) {
            $baselineOverall = (float) ($baseline['overall'] ?? 0);
            $drop = $baselineOverall - $overall['pct'];
            if ($drop > self::REGRESSION_POINTS) {
                $failures[] = sprintf(
                    'Overall coverage dropped %.2f points from baseline %.2f%% to %.2f%% (max allowed %.2f).',
                    $drop,
                    $baselineOverall,
                    $overall['pct'],
                    self::REGRESSION_POINTS,
                );
            } else {
                echo sprintf(
                    "Baseline check: overall %.2f%% vs baseline %.2f%% (drop %.2f, limit %.2f).\n",
                    $overall['pct'],
                    $baselineOverall,
                    max(0, $drop),
                    self::REGRESSION_POINTS,
                );
            }
        } else {
            echo "Baseline file missing at {$baselinePath}; regression check skipped.\n";
        }

        if ($writeBaseline) {
            self::writeBaseline($baselinePath, $totals);
            echo "Wrote baseline to {$baselinePath}\n";
        }

        if ($failures !== []) {
            fwrite(STDERR, "\nCoverage gate FAILED:\n- ".implode("\n- ", $failures)."\n");

            return 1;
        }

        echo "\nCoverage gate PASSED.\n";

        return 0;
    }

    /**
     * @return array{overall: array{statements: int, covered: int, pct: float}, areas: array<string, array{statements: int, covered: int, pct: float}>}
     */
    public static function summarize(SimpleXMLElement $clover): array
    {
        $overallStatements = 0;
        $overallCovered = 0;
        $areas = [];
        foreach (self::AREA_PREFIXES as $area) {
            $areas[$area] = ['statements' => 0, 'covered' => 0, 'pct' => 0.0];
        }

        foreach ($clover->project->file ?? [] as $file) {
            $name = self::normalizePath((string) ($file['name'] ?? ''));
            if ($name === '' || ! self::isApplicationPath($name) || self::isExcluded($name)) {
                continue;
            }

            $metrics = $file->metrics;
            $statements = (int) ($metrics['statements'] ?? 0);
            $covered = (int) ($metrics['coveredstatements'] ?? 0);
            $overallStatements += $statements;
            $overallCovered += $covered;

            foreach (self::AREA_PREFIXES as $area) {
                $prefix = self::normalizePath($area);
                if (str_starts_with($name, $prefix.'/') || str_contains($name, '/'.$prefix.'/')) {
                    $areas[$area]['statements'] += $statements;
                    $areas[$area]['covered'] += $covered;
                }
            }
        }

        // Fallback: some clover writers nest packages.
        if ($overallStatements === 0) {
            foreach ($clover->xpath('//file') ?: [] as $file) {
                $name = self::normalizePath((string) ($file['name'] ?? ''));
                if ($name === '' || ! self::isApplicationPath($name) || self::isExcluded($name)) {
                    continue;
                }

                $metrics = $file->metrics;
                $statements = (int) ($metrics['statements'] ?? 0);
                $covered = (int) ($metrics['coveredstatements'] ?? 0);
                $overallStatements += $statements;
                $overallCovered += $covered;

                foreach (self::AREA_PREFIXES as $area) {
                    $prefix = self::normalizePath($area);
                    if (str_starts_with($name, $prefix.'/') || str_contains($name, '/'.$prefix.'/')) {
                        $areas[$area]['statements'] += $statements;
                        $areas[$area]['covered'] += $covered;
                    }
                }
            }
        }

        foreach ($areas as $area => $stats) {
            $areas[$area]['pct'] = self::pct($stats['covered'], $stats['statements']);
        }

        return [
            'overall' => [
                'statements' => $overallStatements,
                'covered' => $overallCovered,
                'pct' => self::pct($overallCovered, $overallStatements),
            ],
            'areas' => $areas,
        ];
    }

    private static function loadClover(string $path): SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_file($path);
        libxml_use_internal_errors($previous);

        if (! $xml instanceof SimpleXMLElement) {
            throw new RuntimeException("Unable to parse clover XML: {$path}");
        }

        return $xml;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function loadBaseline(string $path): ?array
    {
        if (! is_file($path)) {
            return null;
        }

        /** @var array<string, mixed>|null $decoded */
        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param  array{overall: array{statements: int, covered: int, pct: float}, areas: array<string, array{statements: int, covered: int, pct: float}>}  $totals
     */
    private static function writeBaseline(string $path, array $totals): void
    {
        $payload = [
            'overall' => round($totals['overall']['pct'], 2),
            'areas' => [],
            'updated_at' => gmdate('Y-m-d'),
            'source' => 'P01.7-fix-001',
            'statements' => [
                'overall' => $totals['overall']['statements'],
                'covered' => $totals['overall']['covered'],
            ],
        ];

        foreach ($totals['areas'] as $area => $stats) {
            $payload['areas'][$area] = round($stats['pct'], 2);
        }

        $dir = dirname($path);
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        file_put_contents(
            $path,
            json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n",
        );
    }

    /**
     * @param  array{overall: array{statements: int, covered: int, pct: float}, areas: array<string, array{statements: int, covered: int, pct: float}>}  $totals
     */
    private static function printTable(array $totals): void
    {
        echo "\nCoverage gate summary\n";
        echo str_pad('Area', 28).str_pad('Covered', 12).str_pad('Statements', 12).str_pad('Pct', 10)."Status\n";
        echo str_repeat('-', 72)."\n";

        $overall = $totals['overall'];
        echo self::row('Overall', $overall, self::OVERALL_TARGET);

        foreach (self::AREA_PREFIXES as $area) {
            $stats = $totals['areas'][$area];
            $statusTarget = $stats['statements'] < self::MIN_STATEMENTS ? null : self::AREA_TARGET;
            echo self::row($area, $stats, $statusTarget);
        }

        echo "\n";
    }

    /**
     * @param  array{statements: int, covered: int, pct: float}  $stats
     */
    private static function row(string $label, array $stats, ?float $target): string
    {
        if ($target === null) {
            $status = 'SKIP';
        } elseif ($stats['pct'] >= $target) {
            $status = 'PASS';
        } else {
            $status = 'FAIL';
        }

        return str_pad($label, 28)
            .str_pad((string) $stats['covered'], 12)
            .str_pad((string) $stats['statements'], 12)
            .str_pad(sprintf('%.2f%%', $stats['pct']), 10)
            .$status
            ."\n";
    }

    private static function pct(int $covered, int $statements): float
    {
        if ($statements === 0) {
            return 0.0;
        }

        return round(($covered / $statements) * 100, 2);
    }

    private static function normalizePath(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $path = preg_replace('#^[A-Za-z]:/#', '', $path) ?? $path;

        return ltrim($path, '/');
    }

    private static function isApplicationPath(string $normalized): bool
    {
        return str_contains($normalized, '/app/')
            || str_starts_with($normalized, 'app/')
            || str_contains($normalized, '/modules/')
            || str_starts_with($normalized, 'modules/');
    }

    private static function isExcluded(string $normalized): bool
    {
        foreach (self::EXCLUDE_FRAGMENTS as $fragment) {
            $needle = str_replace('\\', '/', $fragment);
            if (str_contains($normalized, $needle)) {
                return true;
            }
        }

        return false;
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    try {
        exit(CoverageGate::main($argv));
    } catch (Throwable $e) {
        fwrite(STDERR, $e->getMessage()."\n");
        exit(1);
    }
}
