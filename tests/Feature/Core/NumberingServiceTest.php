<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Core\Data\NumberingFormat;
use Modules\Core\Data\ScopeRef;
use Modules\Core\Enums\NumberingResetPolicy;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Models\NumberingSequence;
use Modules\Core\Services\NumberingService;
use Modules\Core\Support\Registries\NumberingFormatRegistry;
use Symfony\Component\Process\Process;
use Tests\Support\TwoTenantFixture;

it('throws when NumberingService::next is called outside a database transaction', function (): void {
    $fixture = TwoTenantFixture::create();

    while (DB::transactionLevel() > 0) {
        DB::commit();
    }

    app(NumberingFormatRegistry::class)->register('test_no_tx', new NumberingFormat(
        format: 'TX-{SEQ:4}',
        padding: 4,
        isGapless: false,
        resetPolicy: NumberingResetPolicy::Never,
    ));

    inTenant($fixture->orgA, static function () use ($fixture): void {
        expect(static fn (): string => app(NumberingService::class)->next(
            'test_no_tx',
            ScopeRef::organization($fixture->orgA->id),
        ))->toThrow(DomainRuleViolation::class);
    });
});

it('generates 20 unique sequential numbers across 20 parallel transactions with no duplicates or gaps', function (): void {
    $fixture = TwoTenantFixture::create();
    $orgId = $fixture->orgA->id;
    $branchId = $fixture->tenantA['branch1']->id;
    $database = DB::connection()->getDatabaseName();

    while (DB::transactionLevel() > 0) {
        DB::commit();
    }

    $workerScript = tempnam(sys_get_temp_dir(), 'darsora_num_');
    expect($workerScript)->not->toBeFalse();

    $php = <<<'PHP'
<?php
declare(strict_types=1);

require $argv[1] . '/vendor/autoload.php';
$app = require $argv[1] . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$orgId = (int) $argv[2];
$branchId = (int) $argv[3];

app(Modules\Core\Support\Registries\NumberingFormatRegistry::class)->register(
    'concurrency_receipt',
    new Modules\Core\Data\NumberingFormat(
        format: '{BRANCH}-{YYYY}-{SEQ:6}',
        padding: 6,
        isGapless: true,
        resetPolicy: Modules\Core\Enums\NumberingResetPolicy::Yearly,
    ),
);

Modules\Core\Tenancy\Tenancy::actAs($orgId, $branchId);

$number = Illuminate\Support\Facades\DB::transaction(function () use ($branchId): string {
    return app(Modules\Core\Services\NumberingService::class)->nextGapless(
        'concurrency_receipt',
        Modules\Core\Data\ScopeRef::branch($branchId),
        '2026',
    );
});

echo $number;
PHP;

    file_put_contents((string) $workerScript, $php);

    try {
        $processes = [];
        $env = [
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => (string) config('database.connections.mysql.host', '127.0.0.1'),
            'DB_PORT' => (string) config('database.connections.mysql.port', '3306'),
            'DB_DATABASE' => $database,
            'DB_USERNAME' => (string) config('database.connections.mysql.username', 'root'),
            'DB_PASSWORD' => (string) config('database.connections.mysql.password', ''),
            'APP_KEY' => (string) config('app.key'),
        ];

        for ($i = 0; $i < 20; $i++) {
            $process = new Process(
                [PHP_BINARY, (string) $workerScript, base_path(), (string) $orgId, (string) $branchId],
                base_path(),
                $env,
                null,
                30.0,
            );
            $process->start();
            $processes[] = $process;
        }

        $numbers = [];
        foreach ($processes as $process) {
            $process->wait();
            $combined = trim($process->getErrorOutput()."\n".$process->getOutput());
            expect($process->isSuccessful())->toBeTrue($combined);

            $number = trim($process->getOutput());
            // Refuse treating SQL/exception dumps as allocated numbers (e.g. deadlock text on stdout).
            expect($number)->toMatch('/^ALPHA-B1-2026-\d{6}$/')
                ->and($process->getExitCode())->toBe(0);
            $numbers[] = $number;
        }

        sort($numbers);

        $expected = [];
        for ($n = 1; $n <= 20; $n++) {
            $expected[] = sprintf('ALPHA-B1-2026-%06d', $n);
        }

        expect($numbers)->toBe($expected)
            ->and(count(array_unique($numbers)))->toBe(20);
    } finally {
        @unlink((string) $workerScript);
    }
});

it('does not leave a gap when a gapless sequence transaction rolls back', function (): void {
    $fixture = TwoTenantFixture::create();

    app(NumberingFormatRegistry::class)->register('gapless_receipt', new NumberingFormat(
        format: '{BRANCH}-R-{SEQ:5}',
        padding: 5,
        isGapless: true,
        resetPolicy: NumberingResetPolicy::Never,
    ));

    inBranch($fixture->orgA, $fixture->tenantA['branch1'], static function () use ($fixture): void {
        $service = app(NumberingService::class);
        $scope = ScopeRef::branch($fixture->tenantA['branch1']->id);

        $first = DB::transaction(static fn (): string => $service->nextGapless('gapless_receipt', $scope));
        expect($first)->toBe('ALPHA-B1-R-00001');

        try {
            DB::transaction(static function () use ($service, $scope): void {
                $rolledBack = $service->nextGapless('gapless_receipt', $scope);
                expect($rolledBack)->toBe('ALPHA-B1-R-00002');
                throw new RuntimeException('Simulated payment failure');
            });
        } catch (RuntimeException) {
            // Expected rollback
        }

        $second = DB::transaction(static fn (): string => $service->nextGapless('gapless_receipt', $scope));
        expect($second)->toBe('ALPHA-B1-R-00002');
    });
});

it('renders format tokens and resets sequence on yearly boundary', function (): void {
    $fixture = TwoTenantFixture::create();

    app(NumberingFormatRegistry::class)->register('admission_no', new NumberingFormat(
        format: '{INST}/{BRANCH}/{FY}/{YY}/{MM}/{SEQ:4}',
        padding: 4,
        isGapless: false,
        resetPolicy: NumberingResetPolicy::Yearly,
    ));

    Carbon::setTestNow('2026-11-15 10:00:00');

    try {
        inBranch($fixture->orgA, $fixture->tenantA['branch1'], static function () use ($fixture): void {
            $service = app(NumberingService::class);
            $scope = ScopeRef::branch($fixture->tenantA['branch1']->id);

            $instCode = strtoupper((string) $fixture->tenantA['institution']->short_name);

            $num2026a = DB::transaction(static fn (): string => $service->next('admission_no', $scope));
            $num2026b = DB::transaction(static fn (): string => $service->next('admission_no', $scope));

            expect($num2026a)->toBe("{$instCode}/ALPHA-B1/2026-27/26/11/0001")
                ->and($num2026b)->toBe("{$instCode}/ALPHA-B1/2026-27/26/11/0002");

            Carbon::setTestNow('2027-01-05 10:00:00');

            $num2027 = DB::transaction(static fn (): string => $service->next('admission_no', $scope));
            expect($num2027)->toBe("{$instCode}/ALPHA-B1/2026-27/27/01/0001");

            expect(NumberingSequence::query()->where('sequence_key', 'admission_no')->count())->toBe(2);
        });
    } finally {
        Carbon::setTestNow();
    }
});
