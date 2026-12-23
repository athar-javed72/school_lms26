<?php

declare(strict_types=1);

namespace Modules\Notification\Adapters;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Notification\Contracts\SmsGateway;
use Modules\Notification\Data\ProviderResult;
use Modules\Notification\Services\SmsSegmentCounter;

/**
 * Development gateway: writes to the integrations log instead of an aggregator.
 * The message text is logged only in local so OTP codes never reach shared logs.
 */
final class LogSmsGateway implements SmsGateway
{
    public function __construct(
        private readonly SmsSegmentCounter $counter,
    ) {}

    public function send(string $to, string $body, bool $unicode): ProviderResult
    {
        $digits = preg_replace('/\D+/', '', $to) ?? '';
        $count = $this->counter->count($body);

        $summary = [
            'driver' => 'log',
            'to' => strlen($digits) > 4 ? str_repeat('*', strlen($digits) - 4).substr($digits, -4) : $digits,
            'unicode' => $unicode,
            'body_length' => $count['length'],
            'segments' => $count['segments'],
            'charset' => $count['charset'],
        ];

        if (app()->environment('production')) {
            return ProviderResult::failed('The log SMS gateway cannot be used in production.', $summary);
        }

        $logContext = $summary;
        if (app()->environment('local')) {
            $logContext['to'] = $to;
            $logContext['body'] = $body;
        }

        Log::channel('integrations')->info('[DEV-ONLY] SMS logged instead of sent.', $logContext);

        return ProviderResult::succeeded(
            providerMessageId: 'log-'.Str::lower((string) Str::ulid()),
            requestSummary: $summary,
            responseCode: '200',
            responseBody: null,
            costUnits: (float) $count['segments'],
        );
    }
}
