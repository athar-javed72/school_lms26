<?php

declare(strict_types=1);

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Core\Concerns\DispatchesWithTenant;
use Modules\Core\Exceptions\MissingTenantContext;
use Modules\Core\Jobs\Middleware\TenantAware;
use Modules\Core\Tenancy\Tenancy;
use Modules\Core\Tenancy\TenantContext;
use Modules\Organization\Models\Room;
use Tests\Support\TwoTenantFixture;

final class RecordVisibleRoomsJob implements ShouldQueue
{
    use Dispatchable;
    use DispatchesWithTenant;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        public string $resultKey,
        public bool $shouldThrow = false,
    ) {}

    public function handle(): void
    {
        if ($this->shouldThrow) {
            throw new RuntimeException('Simulated job failure');
        }

        $context = Tenancy::current();
        $roomCodes = Room::query()->pluck('code')->sort()->values()->all();

        Cache::put($this->resultKey, [
            'organization_id' => $context->organizationId,
            'branch_id' => $context->activeBranchId,
            'user_id' => $context->userId,
            'correlation_id' => $context->correlationId,
            'room_codes' => $roomCodes,
        ], 60);
    }
}

final class PayloadOnlyTenantJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        public string $resultKey,
    ) {}

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new TenantAware];
    }

    public function handle(): void
    {
        Cache::put($this->resultKey, [
            'organization_id' => Tenancy::current()->organizationId,
            'room_codes' => Room::query()->pluck('code')->sort()->values()->all(),
        ], 60);
    }
}

it('captures tenant context at dispatch, restores it on database queue worker, and processes only dispatching tenant rows', function (): void {
    $fixture = TwoTenantFixture::create();
    $resultKey = 'job-result-'.uniqid('', true);

    inBranch($fixture->orgA, $fixture->tenantA['branch1'], static function () use ($resultKey): void {
        $context = Tenancy::current();
        $context->userId = 77;
        $context->correlationId = '01JTESTCORRELATION00000001';

        RecordVisibleRoomsJob::dispatch($resultKey)->onConnection('database');
    });

    // Ensure current process has NO context (or a different tenant context) when worker runs
    Tenancy::actAs($fixture->orgB, $fixture->tenantB['branch1']);

    expect(DB::table('jobs')->count())->toBe(1);

    $this->artisan('queue:work', [
        'connection' => 'database',
        '--once' => true,
        '--tries' => 1,
        '--no-interaction' => true,
    ])->assertExitCode(0);

    expect(DB::table('failed_jobs')->get()->all())->toBe([])
        ->and(DB::table('jobs')->count())->toBe(0);

    /** @var array{organization_id: int, branch_id: ?int, user_id: ?int, correlation_id: ?string, room_codes: list<string>}|null $result */
    $result = Cache::get($resultKey);

    expect($result)->not->toBeNull()
        ->and($result['organization_id'])->toBe($fixture->orgA->id)
        ->and($result['branch_id'])->toBe($fixture->tenantA['branch1']->id)
        ->and($result['user_id'])->toBe(77)
        ->and($result['correlation_id'])->toBe('01JTESTCORRELATION00000001')
        ->and($result['room_codes'])->toBe(['R101']);

    // Worker restored the pre-existing context after the job completed
    expect(Tenancy::current()->organizationId)->toBe($fixture->orgB->id)
        ->and(Tenancy::current()->activeBranchId)->toBe($fixture->tenantB['branch1']->id);

    Tenancy::forget();
});

it('fails with MissingTenantContext when a TenantAware job is dispatched without context', function (): void {
    Tenancy::forget();

    expect(static fn () => RecordVisibleRoomsJob::dispatch('missing-ctx'))
        ->toThrow(MissingTenantContext::class);
});

it('restores prior TenantContext if a TenantAware job throws during execution', function (): void {
    $fixture = TwoTenantFixture::create();

    inBranch($fixture->orgA, $fixture->tenantA['branch1'], static function (): void {
        RecordVisibleRoomsJob::dispatch('failing-job', shouldThrow: true)->onConnection('database');
    });

    Tenancy::forget();

    $this->artisan('queue:work', [
        'connection' => 'database',
        '--once' => true,
        '--tries' => 1,
        '--no-interaction' => true,
    ]);

    expect(app(TenantContext::class)->hasOrganization())->toBeFalse();
});

it('restores tenant context from queue payload for jobs using TenantAware middleware directly', function (): void {
    $fixture = TwoTenantFixture::create();
    $resultKey = 'payload-job-'.uniqid('', true);

    inBranch($fixture->orgA, $fixture->tenantA['branch2'], static function () use ($resultKey): void {
        PayloadOnlyTenantJob::dispatch($resultKey)->onConnection('database');
    });

    Tenancy::forget();

    $this->artisan('queue:work', [
        'connection' => 'database',
        '--once' => true,
        '--tries' => 1,
        '--no-interaction' => true,
    ])->assertExitCode(0);

    expect(Cache::get($resultKey))->toBe([
        'organization_id' => $fixture->orgA->id,
        'room_codes' => ['R201'],
    ]);
});
