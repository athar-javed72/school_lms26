<?php

declare(strict_types=1);

namespace Modules\Notification\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use InvalidArgumentException;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Identity\Models\User;
use Modules\Notification\Data\ProviderResult;
use Modules\Notification\Models\NotificationProvider;
use Modules\Notification\Services\SmsGatewayFactory;
use Modules\Notification\Services\SmsSegmentCounter;

/**
 * SCR-NTF-006 test send: one SMS to the acting user's own verified mobile, never to an arbitrary
 * number, so the screen cannot be used to message third parties.
 */
final class TestNotificationProvider
{
    private const MAX_TESTS_PER_MINUTE = 3;

    public function __construct(
        private readonly SmsGatewayFactory $gateways,
        private readonly SmsSegmentCounter $segments,
    ) {}

    public function execute(User $actor, NotificationProvider $provider): ProviderResult
    {
        $mobile = is_string($actor->mobile_e164) ? trim($actor->mobile_e164) : '';
        if ($mobile === '') {
            throw new DomainRuleViolation(
                errorCode: 'notification.provider_test_no_mobile',
                translationKey: 'notification::errors.provider_test_no_mobile',
            );
        }

        $limiterKey = "org:{$provider->organization_id}:notification:provider-test:{$actor->id}:v1";
        if (RateLimiter::tooManyAttempts($limiterKey, self::MAX_TESTS_PER_MINUTE)) {
            throw new DomainRuleViolation(
                errorCode: 'notification.provider_test_throttled',
                translationKey: 'notification::errors.provider_test_throttled',
            );
        }
        RateLimiter::hit($limiterKey, 60);

        $body = (string) __('notification::screens.providers.test_message', [
            'product' => (string) config('darsora.product_name', 'Darsora'),
            'provider' => $provider->name,
        ], $actor->locale ?: null);

        try {
            $result = $this->gateways->forProvider($provider)->send($mobile, $body, $this->segments->isUnicode($body));
        } catch (InvalidArgumentException $exception) {
            $result = ProviderResult::failed($exception->getMessage());
        }

        DB::transaction(static function () use ($provider, $result): void {
            $provider->fill([
                'last_tested_at' => now(),
                'last_test_status' => $result->success ? 'ok' : 'failed',
            ])->save();
        });

        return $result;
    }
}
