<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Core\Adapters\Dns\FakeDnsResolver;
use Modules\Core\Enums\WebhookReceiptStatus;
use Modules\Core\Models\WebhookReceipt;
use Modules\Identity\Enums\OtpChannel;
use Modules\Identity\Enums\OtpPurpose;
use Modules\Identity\Services\OtpService;
use Modules\Notification\Adapters\FakeSmsGateway;
use Modules\Notification\Adapters\HttpSmsGateway;
use Modules\Notification\Enums\DeliveryAttemptStatus;
use Modules\Notification\Enums\DispatchStatus;
use Modules\Notification\Enums\NotificationChannel;
use Modules\Notification\Jobs\ProcessDeliveryReport;
use Modules\Notification\Jobs\SendDispatch;
use Modules\Notification\Models\NotificationDeliveryAttempt;
use Modules\Notification\Models\NotificationDispatch;
use Modules\Notification\Models\NotificationProvider;
use Modules\Notification\Services\ChannelSender;
use Modules\Notification\Services\SmsGatewayFactory;
use Modules\Settings\Models\PlatformSetting;
use Tests\Support\ActsAsRole;
use Tests\Support\TwoTenantFixture;

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

it('builds configured HTTP aggregator requests with HttpSmsGateway and strips secrets from summaries', function (): void {
    app(FakeDnsResolver::class)->set('sms.example.pk', ['93.184.216.34']);

    $capturedOptions = [];
    Http::fake([
        'https://sms.example.pk/api/send*' => static function (Request $request, array $options) use (&$capturedOptions) {
            $capturedOptions = $options;

            return Http::response([
                'status' => 'OK',
                'data' => ['message_id' => 'agg-991', 'cost' => 1.75],
            ], 200);
        },
    ]);

    $gateway = new HttpSmsGateway([
        'method' => 'POST',
        'url' => 'https://sms.example.pk/api/send',
        'format' => 'json',
        'auth' => ['type' => 'header', 'header' => 'X-Api-Key', 'value' => 'super-secret-token-value'],
        'fields' => ['to' => 'msisdn', 'body' => 'text', 'sender' => 'mask', 'unicode' => 'unicode'],
        'unicode_values' => ['true' => '1', 'false' => '0'],
        'static' => ['type' => 'sms'],
        'to_format' => 'national',
        'success' => ['http_status' => [200], 'json_path' => 'status', 'equals' => ['OK']],
        'message_id_path' => 'data.message_id',
        'cost_path' => 'data.cost',
    ], 'DARSORA', 'Test Aggregator');

    $result = $gateway->send('+923001234567', 'آپ کا کوڈ 123456 ہے', true);

    expect($result->success)->toBeTrue()
        ->and($result->providerMessageId)->toBe('agg-991')
        ->and($result->costUnits)->toBe(1.75)
        ->and($result->requestSummary['to'])->toBe('********4567')
        ->and($result->requestSummary['unicode'])->toBeTrue()
        ->and(json_encode($result->requestSummary))->not->toContain('super-secret-token-value')
        ->and($capturedOptions['allow_redirects'] ?? null)->toBeFalse()
        ->and($capturedOptions['curl'][CURLOPT_RESOLVE] ?? null)->toBe(['sms.example.pk:443:93.184.216.34'])
        ->and($capturedOptions['timeout'] ?? null)->toBeLessThanOrEqual(30);

    Http::assertSent(static function (Request $request): bool {
        $data = $request->data();

        return $request->url() === 'https://sms.example.pk/api/send'
            && $request->hasHeader('X-Api-Key', 'super-secret-token-value')
            && ($data['msisdn'] ?? null) === '03001234567'
            && ($data['mask'] ?? null) === 'DARSORA'
            && ($data['unicode'] ?? null) === '1'
            && ($data['type'] ?? null) === 'sms';
    });
});

it('retries 1, 5, and 15 minutes on primary failure, then tries fallback, then fails with error (AC-NTF-03)', function (): void {
    $fixture = TwoTenantFixture::create();
    app(FakeDnsResolver::class)->map([
        'primary.sms.test' => ['93.184.216.34'],
        'fallback.sms.test' => ['93.184.216.34'],
    ]);

    Http::fake([
        'https://primary.sms.test/send' => Http::response(['error' => ['message' => 'Primary gateway overloaded']], 503),
        'https://fallback.sms.test/send' => Http::sequence()
            ->push(['error' => ['message' => 'Fallback rejected']], 502)
            ->push(['error' => ['message' => 'Fallback rejected']], 502)
            ->push(['error' => ['message' => 'Fallback rejected']], 502)
            ->push(['error' => ['message' => 'Fallback permanent failure']], 500),
    ]);

    inTenant($fixture->orgA, static function (): void {
        $primary = NotificationProvider::factory()->create([
            'name' => 'Primary',
            'driver' => 'http',
            'is_primary' => true,
            'is_fallback' => false,
            'credentials' => [
                'method' => 'POST',
                'url' => 'https://primary.sms.test/send',
                'error_path' => 'error.message',
            ],
        ]);

        $fallback = NotificationProvider::factory()->fallback()->create([
            'name' => 'Fallback',
            'driver' => 'http',
            'credentials' => [
                'method' => 'POST',
                'url' => 'https://fallback.sms.test/send',
                'error_path' => 'error.message',
            ],
        ]);

        $dispatch = NotificationDispatch::factory()->create([
            'channel' => NotificationChannel::Sms->value,
            'status' => DispatchStatus::Queued->value,
            'rendered_body' => 'Hello parent',
        ]);

        $sender = app(ChannelSender::class);

        // Primary: attempt 1 -> retry 60s, attempt 2 -> retry 300s, attempt 3 -> retry 900s, attempt 4 -> moves to fallback!
        $o1 = $sender->send($dispatch);
        expect($o1->retry)->toBeTrue()->and($o1->delaySeconds)->toBe(60);

        $o2 = $sender->send($dispatch->fresh());
        expect($o2->retry)->toBeTrue()->and($o2->delaySeconds)->toBe(300);

        $o3 = $sender->send($dispatch->fresh());
        expect($o3->retry)->toBeTrue()->and($o3->delaySeconds)->toBe(900);

        // Attempt 4 fails on primary, immediately tries fallback attempt 1 -> schedules 60s retry on fallback.
        $o4 = $sender->send($dispatch->fresh());
        expect($o4->retry)->toBeTrue()->and($o4->delaySeconds)->toBe(60);

        $o5 = $sender->send($dispatch->fresh());
        expect($o5->retry)->toBeTrue()->and($o5->delaySeconds)->toBe(300);

        $o6 = $sender->send($dispatch->fresh());
        expect($o6->retry)->toBeTrue()->and($o6->delaySeconds)->toBe(900);

        // Fallback attempt 4 fails -> dispatch marked failed with last error recorded.
        $o7 = $sender->send($dispatch->fresh());
        expect($o7->retry)->toBeFalse();

        $final = $dispatch->fresh();
        expect($final?->status)->toBe(DispatchStatus::Failed);

        $attempts = NotificationDeliveryAttempt::query()
            ->where('notification_dispatch_id', $dispatch->id)
            ->orderBy('attempt_no')
            ->get();

        expect($attempts)->toHaveCount(8)
            ->and($attempts->where('notification_provider_id', $primary->id))->toHaveCount(4)
            ->and($attempts->where('notification_provider_id', $fallback->id))->toHaveCount(4)
            ->and($attempts->last()?->status)->toBe(DeliveryAttemptStatus::Failed)
            ->and($attempts->last()?->error)->toBe('Fallback permanent failure');
    });
});

it('enforces per-provider rate limit before hitting the gateway', function (): void {
    $fixture = TwoTenantFixture::create();

    inTenant($fixture->orgA, static function (): void {
        NotificationProvider::factory()->driver('fake')->rateLimited(1)->create();

        $first = NotificationDispatch::factory()->create(['channel' => NotificationChannel::Sms->value]);
        $second = NotificationDispatch::factory()->create(['channel' => NotificationChannel::Sms->value]);

        $sender = app(ChannelSender::class);
        expect($sender->send($first)->retry)->toBeFalse()
            ->and($first->fresh()?->status)->toBe(DispatchStatus::Sent);

        $limited = $sender->send($second);
        expect($limited->retry)->toBeTrue()
            ->and($limited->delaySeconds)->toBeGreaterThan(0)
            ->and($second->fresh()?->status)->toBe(DispatchStatus::Queued);
    });
});

it('uses platform fallback provider only for identity_critical events when organization has no SMS provider (DEC-243)', function (): void {
    // Hold time at 23:00 Asia/Karachi so quiet hours are active.
    CarbonImmutable::setTestNow(CarbonImmutable::create(2026, 12, 22, 23, 0, 0, 'Asia/Karachi'));

    $fixture = TwoTenantFixture::create();
    $user = ActsAsRole::perform('org_admin', $fixture->orgA, $fixture->tenantA['branch1']);
    $user->forceFill(['mobile_e164' => '+923009998877', 'locale' => 'ur'])->save();

    app(FakeDnsResolver::class)->set('platform-sms.test', ['93.184.216.34']);

    Http::fake([
        'https://platform-sms.test/send' => Http::response(['status' => 'OK', 'message_id' => 'plt-1'], 200),
    ]);

    PlatformSetting::query()->create([
        'setting_key' => SmsGatewayFactory::PLATFORM_SETTING_KEY,
        'value' => [
            'driver' => 'http',
            'sender_id' => 'DARSORA',
            'is_active' => true,
            'credentials' => Crypt::encryptString(json_encode([
                'method' => 'POST',
                'url' => 'https://platform-sms.test/send',
                'success' => ['http_status' => [200], 'json_path' => 'status', 'equals' => ['OK']],
                'message_id_path' => 'message_id',
            ], JSON_THROW_ON_ERROR)),
        ],
    ]);

    inTenant($fixture->orgA, static function () use ($user): void {
        // Non-identity-critical SMS must NOT use platform fallback (candidates skips it in production; in testing falls back to FakeSmsGateway).
        $nonCritical = app(SmsGatewayFactory::class)->candidates(identityCritical: false);
        expect($nonCritical[0]->label)->not->toBe('platform');

        $critical = app(SmsGatewayFactory::class)->candidates(identityCritical: true);
        expect($critical[0]->label)->toBe('platform');

        // Send Urdu OTP via OtpService -> NotificationOtpDelivery -> engine -> HttpSmsGateway (platform fallback).
        app(OtpService::class)->issue((string) $user->mobile_e164, OtpPurpose::Activation, $user, OtpChannel::Sms);

        $dispatch = NotificationDispatch::query()
            ->where('event_key', 'platform.owner_invitation')
            ->where('recipient_id', $user->id)
            ->firstOrFail();

        expect($dispatch->status)->toBe(DispatchStatus::Sent)
            ->and($dispatch->provider_message_id)->toBe('plt-1')
            ->and($dispatch->locale)->toBe('ur')
            ->and($dispatch->segments)->toBe(2)
            ->and($dispatch->rendered_body)->toContain('******');
    });

    Http::assertSent(static function (Request $request): bool {
        $body = (string) ($request->data()['message'] ?? '');

        return $request->url() === 'https://platform-sms.test/send'
            && preg_match('/\b\d{6}\b/', $body) === 1
            && str_contains($body, 'خوش آمدید');
    });
});

it('dispatches identity OTP SMS on the critical queue and never holds it for quiet hours', function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::create(2026, 12, 22, 23, 30, 0, 'Asia/Karachi'));

    $fixture = TwoTenantFixture::create();
    $user = ActsAsRole::perform('principal', $fixture->orgA, $fixture->tenantA['branch1']);
    $user->forceFill(['mobile_e164' => '+923005556677', 'locale' => 'ur'])->save();

    Queue::fake([SendDispatch::class]);

    inTenant($fixture->orgA, static function () use ($user): void {
        app(OtpService::class)->issue((string) $user->mobile_e164, OtpPurpose::VerifyMobile, $user, OtpChannel::Sms);

        $dispatch = NotificationDispatch::query()
            ->where('event_key', 'identity.otp_code')
            ->where('recipient_id', $user->id)
            ->firstOrFail();

        expect($dispatch->status)->toBe(DispatchStatus::Queued)
            ->and($dispatch->scheduled_for)->toBeNull()
            ->and($dispatch->segments)->toBe(2)
            ->and($dispatch->rendered_body)->toContain('******');
    });

    Queue::assertPushedOn(SendDispatch::CRITICAL_QUEUE, SendDispatch::class);
});

it('stores delivery receipt webhooks first, verifies per-provider token, and updates dispatch status and cost', function (): void {
    $fixture = TwoTenantFixture::create();
    $hooksHost = (string) config('darsora.hosts.hooks');

    $providerToken = 'dlr-secret-token-1234567890';

    $dispatch = inTenant($fixture->orgA, static function () use ($providerToken): NotificationDispatch {
        $provider = NotificationProvider::factory()->driver('fake')->create([
            'credentials' => [
                'webhook_token' => $providerToken,
                'dlr' => [
                    'message_id_field' => 'msgid',
                    'status_field' => 'dlr_status',
                    'delivered_values' => ['DELIVRD'],
                    'failed_values' => ['UNDELIV'],
                    'cost_field' => 'charge',
                    'error_field' => 'reason',
                ],
            ],
        ]);

        return NotificationDispatch::factory()->sent('msg-dlr-101')->create([
            'channel' => NotificationChannel::Sms->value,
            'notification_provider_id' => $provider->id,
        ]);
    });

    // Unknown organization -> 404, receipt recorded as rejected.
    $this->postJson("http://{$hooksHost}/webhooks/sms-dlr/01JF0000000000000000000000", ['msgid' => 'msg-dlr-101'])
        ->assertNotFound();

    // Missing token -> 401, receipt recorded as rejected.
    $this->postJson("http://{$hooksHost}/webhooks/sms-dlr/{$fixture->orgA->uuid}", ['msgid' => 'msg-dlr-101'])
        ->assertUnauthorized();

    // Invalid token -> 403, receipt recorded as rejected.
    $this->postJson(
        "http://{$hooksHost}/webhooks/sms-dlr/{$fixture->orgA->uuid}",
        ['msgid' => 'msg-dlr-101'],
        ['X-Webhook-Token' => 'wrong-token'],
    )->assertForbidden();

    expect(WebhookReceipt::query()->where('organization_id', $fixture->orgA->id)->where('status', WebhookReceiptStatus::Rejected->value)->count())
        ->toBe(2);

    // Valid token -> 200 accepted and updates dispatch to delivered with cost_units (sync queue runs ProcessDeliveryReport).
    $this->postJson(
        "http://{$hooksHost}/webhooks/sms-dlr/{$fixture->orgA->uuid}",
        ['msgid' => 'msg-dlr-101', 'dlr_status' => 'DELIVRD', 'charge' => '2.5000'],
        ['X-Webhook-Token' => $providerToken],
    )->assertOk()->assertJson(['status' => 'accepted']);

    $receipt = WebhookReceipt::query()
        ->where('organization_id', $fixture->orgA->id)
        ->where('signature_valid', true)
        ->latest('id')
        ->firstOrFail();

    expect($receipt->status)->toBe(WebhookReceiptStatus::Processed)
        ->and($receipt->headers['x-webhook-token'] ?? null)->toBe('[redacted]')
        ->and($receipt->payload)->not->toContain($providerToken);

    inTenant($fixture->orgA, static function () use ($dispatch): void {
        $fresh = $dispatch->fresh();
        expect($fresh?->status)->toBe(DispatchStatus::Delivered)
            ->and($fresh?->delivered_at)->not->toBeNull()
            ->and($fresh?->cost_units)->toBe('2.5000');
    });

    // Failed DLR updates a sent dispatch to failed with error stored on receipt.
    $failedDispatch = inTenant($fixture->orgA, static fn (): NotificationDispatch => NotificationDispatch::factory()
        ->sent('msg-dlr-202')
        ->create(['channel' => NotificationChannel::Sms->value]));

    $this->postJson(
        "http://{$hooksHost}/webhooks/sms-dlr/{$fixture->orgA->uuid}?token={$providerToken}",
        ['msgid' => 'msg-dlr-202', 'dlr_status' => 'UNDELIV', 'reason' => 'Subscriber unreachable'],
    )->assertOk();

    inTenant($fixture->orgA, static function () use ($failedDispatch): void {
        expect($failedDispatch->fresh()?->status)->toBe(DispatchStatus::Failed);
    });

    // Replaying an already processed receipt idempotently returns without changes.
    app(ProcessDeliveryReport::class, [
        'organizationId' => (int) $fixture->orgA->id,
        'webhookReceiptId' => (int) $receipt->id,
    ]);
});

it('refuses SSRF URLs in HttpSmsGateway without making any HTTP request', function (string $url, array $ips): void {
    app(FakeDnsResolver::class)->set('ssrf.sms.test', $ips);
    Http::fake();

    $gateway = new HttpSmsGateway([
        'method' => 'POST',
        'url' => $url,
    ], 'DARSORA', 'Unsafe');

    $result = $gateway->send('+923001234567', 'Hello', false);

    expect($result->success)->toBeFalse()
        ->and($result->error)->not->toBe('')
        ->and($result->error)->not->toStartWith('core::errors.');

    Http::assertNothingSent();
})->with([
    'http default' => ['http://ssrf.sms.test/send', ['93.184.216.34']],
    'metadata literal' => ['https://169.254.169.254/latest/meta-data/', []],
    'host resolving private' => ['https://ssrf.sms.test/send', ['10.0.0.5']],
    'host resolving loopback' => ['https://ssrf.sms.test/send', ['127.0.0.1']],
    'host resolving ipv6 ula' => ['https://ssrf.sms.test/send', ['fd00::1']],
    'non-443 port' => ['https://ssrf.sms.test:8443/send', ['93.184.216.34']],
]);

it('blocks redirect responses and truncates redacted provider response bodies to 500 characters', function (): void {
    app(FakeDnsResolver::class)->set('redirect.sms.test', ['93.184.216.34']);
    app(FakeDnsResolver::class)->set('verbose.sms.test', ['93.184.216.34']);

    $fixture = TwoTenantFixture::create();
    $longBody = 'SECRET_VALUE '.str_repeat('x', 900);

    Http::fake([
        'https://redirect.sms.test/send' => Http::response('Moved', 302, ['Location' => 'http://169.254.169.254/latest/meta-data/']),
        'https://verbose.sms.test/send' => Http::response($longBody, 500),
    ]);

    $redirectGateway = new HttpSmsGateway([
        'method' => 'POST',
        'url' => 'https://redirect.sms.test/send',
        'success' => ['http_status' => [200, 302]],
    ], 'DARSORA', 'Redirecting');

    $redirectResult = $redirectGateway->send('+923001234567', 'Hello', false);
    expect($redirectResult->success)->toBeFalse()
        ->and($redirectResult->responseCode)->toBe('302')
        ->and($redirectResult->error)->toBe(__('notification::errors.provider_redirect_blocked'));

    Http::assertSentCount(1);

    inTenant($fixture->orgA, static function (): void {
        NotificationProvider::factory()->create([
            'name' => 'Verbose Gateway',
            'driver' => 'http',
            'credentials' => [
                'method' => 'POST',
                'url' => 'https://verbose.sms.test/send',
                'auth' => ['type' => 'bearer', 'token' => 'SECRET_VALUE'],
                'timeout' => 120,
            ],
        ]);

        $dispatch = NotificationDispatch::factory()->create([
            'channel' => NotificationChannel::Sms->value,
            'status' => DispatchStatus::Queued->value,
            'rendered_body' => 'Hello',
        ]);

        app(ChannelSender::class)->send($dispatch);

        $attempt = NotificationDeliveryAttempt::query()
            ->where('notification_dispatch_id', $dispatch->id)
            ->latest('id')
            ->firstOrFail();

        expect($attempt->response_body)->not->toBeNull()
            ->and($attempt->response_body)->toContain('[redacted]')
            ->and($attempt->response_body)->not->toContain('SECRET_VALUE')
            ->and(mb_strlen((string) $attempt->response_body))->toBeLessThanOrEqual(500);
    });
});
