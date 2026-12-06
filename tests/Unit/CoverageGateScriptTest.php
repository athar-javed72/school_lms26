<?php

declare(strict_types=1);

/**
 * @coversNothing
 */
it('fails the coverage gate when overall statements drop below the target', function (): void {
    $fixture = sys_get_temp_dir().DIRECTORY_SEPARATOR.'darsora-coverage-gate-fail.xml';
    $baseline = sys_get_temp_dir().DIRECTORY_SEPARATOR.'darsora-coverage-baseline-fail.json';

    file_put_contents($fixture, <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<coverage generated="1">
  <project timestamp="1">
    <file name="/repo/modules/Identity/Services/PermissionResolver.php">
      <metrics statements="100" coveredstatements="96" />
    </file>
    <file name="/repo/modules/Core/Tenancy/Tenancy.php">
      <metrics statements="100" coveredstatements="96" />
    </file>
    <file name="/repo/modules/Core/Money/Money.php">
      <metrics statements="100" coveredstatements="96" />
    </file>
    <file name="/repo/modules/Approval/Providers/ApprovalServiceProvider.php">
      <metrics statements="1" coveredstatements="1" />
    </file>
    <file name="/repo/app/Providers/AppServiceProvider.php">
      <metrics statements="100" coveredstatements="50" />
    </file>
  </project>
</coverage>
XML);

    file_put_contents($baseline, json_encode([
        'overall' => 90.0,
        'areas' => [
            'modules/Identity' => 96.0,
            'modules/Core/Tenancy' => 96.0,
            'modules/Core/Money' => 96.0,
            'modules/Approval' => 100.0,
        ],
    ], JSON_THROW_ON_ERROR));

    $script = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'deploy'.DIRECTORY_SEPARATOR.'scripts'.DIRECTORY_SEPARATOR.'check-coverage.php';
    $command = escapeshellarg(PHP_BINARY).' '.escapeshellarg($script).' '.escapeshellarg($fixture).' '.escapeshellarg($baseline);
    exec($command.' 2>&1', $output, $exitCode);

    expect($exitCode)->toBe(1)
        ->and(implode("\n", $output))->toContain('Coverage gate FAILED')
        ->and(implode("\n", $output))->toContain('Overall coverage');

    @unlink($fixture);
    @unlink($baseline);
});

it('passes the coverage gate when thresholds and baseline are met', function (): void {
    $fixture = sys_get_temp_dir().DIRECTORY_SEPARATOR.'darsora-coverage-gate-pass.xml';
    $baseline = sys_get_temp_dir().DIRECTORY_SEPARATOR.'darsora-coverage-baseline-pass.json';

    file_put_contents($fixture, <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<coverage generated="1">
  <project timestamp="1">
    <file name="/repo/modules/Identity/Services/PermissionResolver.php">
      <metrics statements="200" coveredstatements="190" />
    </file>
    <file name="/repo/modules/Core/Tenancy/Tenancy.php">
      <metrics statements="100" coveredstatements="96" />
    </file>
    <file name="/repo/modules/Core/Money/Money.php">
      <metrics statements="100" coveredstatements="96" />
    </file>
    <file name="/repo/modules/Approval/Providers/ApprovalServiceProvider.php">
      <metrics statements="1" coveredstatements="1" />
    </file>
    <file name="/repo/app/Providers/AppServiceProvider.php">
      <metrics statements="100" coveredstatements="90" />
    </file>
  </project>
</coverage>
XML);

    file_put_contents($baseline, json_encode([
        'overall' => 85.0,
        'areas' => [
            'modules/Identity' => 95.0,
            'modules/Core/Tenancy' => 95.0,
            'modules/Core/Money' => 95.0,
            'modules/Approval' => 100.0,
        ],
    ], JSON_THROW_ON_ERROR));

    $script = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'deploy'.DIRECTORY_SEPARATOR.'scripts'.DIRECTORY_SEPARATOR.'check-coverage.php';
    $command = escapeshellarg(PHP_BINARY).' '.escapeshellarg($script).' '.escapeshellarg($fixture).' '.escapeshellarg($baseline);
    exec($command.' 2>&1', $output, $exitCode);

    expect($exitCode)->toBe(0)
        ->and(implode("\n", $output))->toContain('Coverage gate PASSED');

    @unlink($fixture);
    @unlink($baseline);
});
