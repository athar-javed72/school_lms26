<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Models\IdempotencyKey;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Models\User;
use Tests\Support\TwoTenantFixture;

it('requires an idempotency key when middleware mode is required', function (): void {
    $fixture = TwoTenantFixture::create();
    $user = User::factory()->inOrganization($fixture->orgA)->create();
    $host = $fixture->tenantA['domain']->domain;

    Route::middleware(['tenant.web', 'auth', 'idempotent:required'])
        ->post('/test-idempotent-required', static fn () => response()->json(['ok' => true]))
        ->name('test.idempotent.required');

    test()->withoutExceptionHandling();

    expect(static fn () => test()->actingAs($user)
        ->postJson("http://{$host}/test-idempotent-required", ['amount' => 1]))
        ->toThrow(DomainRuleViolation::class);
});

it('re-executes after an expired key and replays reference metadata without cache', function (): void {
    $fixture = TwoTenantFixture::create();
    $user = User::factory()->inOrganization($fixture->orgA)->create();
    $host = $fixture->tenantA['domain']->domain;
    $executions = 0;

    Route::middleware(['tenant.web', 'auth', 'idempotent'])
        ->post('/test-idempotent-expired', static function (Request $request) use (&$executions) {
            $executions++;
            $request->attributes->set('_idempotency_ref_type', 'payment');
            $request->attributes->set('_idempotency_ref_id', 99);

            return response('plain-text-ok', 201);
        })
        ->name('test.idempotent.expired');

    inTenant($fixture->orgA, static function () use ($user): void {
        IdempotencyKey::factory()->create([
            'user_id' => $user->id,
            'idempotency_key' => 'expired-replay',
            'route_name' => 'test.idempotent.expired',
            'request_hash' => hash('sha256', 'stale'),
            'response_status' => 201,
            'response_ref_type' => 'payment',
            'response_ref_id' => 42,
            'expires_at' => now()->subMinute(),
        ]);
    });

    $fresh = $this->actingAs($user)
        ->withHeader('Idempotency-Key', 'expired-replay')
        ->post("http://{$host}/test-idempotent-expired", ['amount' => 7000]);

    $fresh->assertStatus(201)
        ->assertSee('plain-text-ok');

    expect($executions)->toBe(1);

    $this->flushHeaders();

    $replay = $this->actingAs($user)
        ->withHeader('Idempotency-Key', 'expired-replay')
        ->post("http://{$host}/test-idempotent-expired", ['amount' => 7000]);

    $replay->assertStatus(201)
        ->assertHeader('X-Idempotency-Replayed', 'true')
        ->assertSee('plain-text-ok');

    expect($executions)->toBe(1);
});

it('drops pending keys when the handler throws or returns a server error', function (): void {
    $fixture = TwoTenantFixture::create();
    $user = User::factory()->inOrganization($fixture->orgA)->create();
    $host = $fixture->tenantA['domain']->domain;

    Route::middleware(['tenant.web', 'auth', 'idempotent'])
        ->post('/test-idempotent-failure', static function (Request $request) {
            if ($request->boolean('boom')) {
                throw new RuntimeException('Simulated failure');
            }

            return response()->json(['ok' => true], 500);
        })
        ->name('test.idempotent.failure');

    try {
        $this->actingAs($user)
            ->withHeader('Idempotency-Key', 'fail-key')
            ->postJson("http://{$host}/test-idempotent-failure", ['boom' => true]);
    } catch (RuntimeException) {
    }

    Tenancy::bypass(static function () use ($user): void {
        expect(IdempotencyKey::query()->where('idempotency_key', 'fail-key')->where('user_id', $user->id)->exists())->toBeFalse();
    }, 'verify idempotency row removed after exception');

    $this->flushHeaders();

    $this->actingAs($user)
        ->withHeader('Idempotency-Key', 'fail-key-500')
        ->postJson("http://{$host}/test-idempotent-failure", ['boom' => false])
        ->assertStatus(500);

    Tenancy::bypass(static function () use ($user): void {
        expect(IdempotencyKey::query()->where('idempotency_key', 'fail-key-500')->where('user_id', $user->id)->exists())->toBeFalse();
    }, 'verify idempotency row removed after 500');
});
