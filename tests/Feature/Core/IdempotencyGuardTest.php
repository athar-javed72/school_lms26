<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Models\IdempotencyKey;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Models\User;
use Tests\Support\TwoTenantFixture;

it('replays the first JSON and redirect response for identical idempotency key and payload, and returns 422 on payload mismatch', function (): void {
    $fixture = TwoTenantFixture::create();
    $user = User::factory()->inOrganization($fixture->orgA)->create();
    $host = $fixture->tenantA['domain']->domain;

    $counter = 0;

    Route::middleware(['tenant.web', 'auth', 'idempotent'])
        ->post('/test-idempotent-json', static function (Request $request) use (&$counter) {
            $counter++;

            return response()->json([
                'execution' => $counter,
                'amount' => $request->input('amount'),
            ], 201);
        })
        ->name('test.idempotent.json');

    Route::middleware(['tenant.web', 'auth', 'idempotent'])
        ->post('/test-idempotent-redirect', static function () use (&$counter) {
            $counter++;

            return redirect('/test-done-'.$counter);
        })
        ->name('test.idempotent.redirect');

    // JSON replay + mismatch
    $firstJson = $this->actingAs($user)
        ->withHeader('Idempotency-Key', 'pay-001')
        ->postJson("http://{$host}/test-idempotent-json", ['amount' => 5000]);

    $firstJson->assertCreated()
        ->assertJson(['execution' => 1, 'amount' => 5000]);

    $replayJson = $this->actingAs($user)
        ->withHeader('Idempotency-Key', 'pay-001')
        ->postJson("http://{$host}/test-idempotent-json", ['amount' => 5000]);

    $replayJson->assertCreated()
        ->assertHeader('X-Idempotency-Replayed', 'true')
        ->assertJson(['execution' => 1, 'amount' => 5000]);

    expect($counter)->toBe(1);

    // Same key with different payload -> 422
    $mismatch = $this->actingAs($user)
        ->withHeader('Idempotency-Key', 'pay-001')
        ->postJson("http://{$host}/test-idempotent-json", ['amount' => 6000]);

    $mismatch->assertStatus(422)
        ->assertJsonPath('code', 'core.idempotency_key_mismatch');

    // Form field _idempotency + Redirect replay (flush persistent test headers first)
    $this->flushHeaders();

    $firstRedirect = $this->actingAs($user)
        ->post("http://{$host}/test-idempotent-redirect", [
            '_idempotency' => 'form-001',
            'note' => 'Fee payment',
        ]);

    $firstRedirect->assertRedirect('/test-done-2');

    $replayRedirect = $this->actingAs($user)
        ->post("http://{$host}/test-idempotent-redirect", [
            '_idempotency' => 'form-001',
            'note' => 'Fee payment',
        ]);

    $replayRedirect->assertRedirect('/test-done-2')
        ->assertHeader('X-Idempotency-Replayed', 'true');

    expect($counter)->toBe(2);
});

it('renders unique per-render hidden inputs with @idempotencyField', function (): void {
    $first = Blade::render('@idempotencyField');
    $second = Blade::render('@idempotencyField');

    expect($first)->toContain('<input type="hidden" name="_idempotency" value="')
        ->and($second)->toContain('<input type="hidden" name="_idempotency" value="')
        ->and($first)->not->toBe($second);
});

it('purges expired idempotency keys and old temporary files via console commands', function (): void {
    $fixture = TwoTenantFixture::create();
    Storage::fake('tmp');

    inTenant($fixture->orgA, static function (): void {
        IdempotencyKey::factory()->create([
            'idempotency_key' => 'expired-key',
            'expires_at' => now()->subMinute(),
        ]);

        IdempotencyKey::factory()->create([
            'idempotency_key' => 'active-key',
            'expires_at' => now()->addHours(12),
        ]);
    });

    $this->artisan('core:purge-idempotency-keys')->assertSuccessful();

    Tenancy::bypass(static function (): void {
        expect(IdempotencyKey::query()->where('idempotency_key', 'expired-key')->exists())->toBeFalse()
            ->and(IdempotencyKey::query()->where('idempotency_key', 'active-key')->exists())->toBeTrue();
    }, 'Verify idempotency purge command');

    Storage::disk('tmp')->put('imports/stale.csv', 'old');
    Storage::disk('tmp')->put('imports/fresh.csv', 'new');
    touch(Storage::disk('tmp')->path('imports/stale.csv'), now()->subHours(25)->getTimestamp());

    $this->artisan('core:purge-temp-files')->assertSuccessful();

    expect(Storage::disk('tmp')->exists('imports/stale.csv'))->toBeFalse()
        ->and(Storage::disk('tmp')->exists('imports/fresh.csv'))->toBeTrue();
});
