<?php

declare(strict_types=1);

namespace Modules\Notification\Adapters;

use Illuminate\Support\Str;
use Modules\Notification\Contracts\SmsGateway;
use Modules\Notification\Data\ProviderResult;

/**
 * Test double: records every send and fails on demand.
 * Bind with app()->instance(SmsGateway::class, $fake) or app()->instance(FakeSmsGateway::class, $fake).
 */
final class FakeSmsGateway implements SmsGateway
{
    /**
     * @var list<array{to: string, body: string, unicode: bool, message_id: string|null, success: bool}>
     */
    public array $sent = [];

    private int $failuresRemaining = 0;

    private bool $alwaysFail = false;

    private string $failureMessage = 'Fake provider failure';

    public function send(string $to, string $body, bool $unicode): ProviderResult
    {
        $summary = ['driver' => 'fake', 'to' => $to, 'unicode' => $unicode, 'body_length' => mb_strlen($body)];

        if ($this->alwaysFail || $this->failuresRemaining > 0) {
            if ($this->failuresRemaining > 0) {
                $this->failuresRemaining--;
            }

            $this->sent[] = ['to' => $to, 'body' => $body, 'unicode' => $unicode, 'message_id' => null, 'success' => false];

            return ProviderResult::failed($this->failureMessage, $summary, '500', '{"status":"error"}');
        }

        $messageId = 'fake-'.Str::lower((string) Str::ulid());
        $this->sent[] = ['to' => $to, 'body' => $body, 'unicode' => $unicode, 'message_id' => $messageId, 'success' => true];

        return ProviderResult::succeeded($messageId, $summary, '200', '{"status":"OK"}', 1.0);
    }

    public function failNext(int $times = 1, string $message = 'Fake provider failure'): self
    {
        $this->failuresRemaining = max(0, $times);
        $this->failureMessage = $message;

        return $this;
    }

    public function failAlways(string $message = 'Fake provider failure'): self
    {
        $this->alwaysFail = true;
        $this->failureMessage = $message;

        return $this;
    }

    public function succeed(): self
    {
        $this->alwaysFail = false;
        $this->failuresRemaining = 0;

        return $this;
    }

    /**
     * @return list<array{to: string, body: string, unicode: bool, message_id: string|null, success: bool}>
     */
    public function successful(): array
    {
        return array_values(array_filter($this->sent, static fn (array $send): bool => $send['success']));
    }

    public function sentTo(string $to): bool
    {
        foreach ($this->sent as $send) {
            if ($send['to'] === $to && $send['success']) {
                return true;
            }
        }

        return false;
    }

    public function reset(): void
    {
        $this->sent = [];
        $this->succeed();
    }
}
