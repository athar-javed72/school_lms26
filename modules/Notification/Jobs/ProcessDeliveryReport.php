<?php

declare(strict_types=1);

namespace Modules\Notification\Jobs;

use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Core\Concerns\DispatchesWithTenant;
use Modules\Core\Enums\WebhookReceiptStatus;
use Modules\Core\Models\WebhookReceipt;
use Modules\Notification\Enums\DispatchStatus;
use Modules\Notification\Enums\NotificationChannel;
use Modules\Notification\Models\NotificationDispatch;
use Modules\Notification\Models\NotificationProvider;
use Modules\Notification\Services\DeliveryReportParser;

/**
 * Applies an SMS delivery report stored first in webhook_receipts (D12 12.8):
 * the dispatch becomes delivered or failed and cost_units is recorded.
 */
final class ProcessDeliveryReport implements ShouldQueue
{
    use Dispatchable;
    use DispatchesWithTenant;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 60];

    public function __construct(
        public readonly int $organizationId,
        public readonly int $webhookReceiptId,
        public readonly ?int $notificationProviderId = null,
    ) {
        $this->tenantOrganizationId = $organizationId;
        $this->tenantCaptured = true;
        $this->onQueue(SendDispatch::QUEUE);
    }

    public function handle(DeliveryReportParser $parser): void
    {
        /** @var WebhookReceipt|null $receipt */
        $receipt = WebhookReceipt::query()
            ->whereKey($this->webhookReceiptId)
            ->where('organization_id', $this->organizationId)
            ->first();

        if ($receipt === null || $receipt->status === WebhookReceiptStatus::Processed) {
            return;
        }

        $payload = $parser->decodePayload($receipt->payload);

        $providers = NotificationProvider::query()
            ->where('channel', NotificationChannel::Sms->value)
            ->when($this->notificationProviderId !== null, fn ($query) => $query->whereKey($this->notificationProviderId))
            ->get();

        $report = $parser->parse($payload, $providers);

        if ($report === null) {
            $this->finish($receipt, WebhookReceiptStatus::Failed, 'Delivery report has no message id.');

            return;
        }

        /** @var NotificationDispatch|null $dispatch */
        $dispatch = NotificationDispatch::query()
            ->where('organization_id', $this->organizationId)
            ->where('provider_message_id', $report['message_id'])
            ->orderByDesc('id')
            ->first();

        if ($dispatch === null) {
            $this->finish($receipt, WebhookReceiptStatus::Failed, 'No dispatch matches the provider message id.');

            return;
        }

        $updates = [];
        if ($report['delivered'] === true && $dispatch->status !== DispatchStatus::Delivered) {
            $updates['status'] = DispatchStatus::Delivered->value;
            $updates['delivered_at'] = CarbonImmutable::now();
        } elseif ($report['delivered'] === false && in_array($dispatch->status, [DispatchStatus::Sent, DispatchStatus::Queued], true)) {
            $updates['status'] = DispatchStatus::Failed->value;
        }

        if ($report['cost'] !== null) {
            $updates['cost_units'] = $report['cost'];
        }

        if ($updates !== []) {
            $dispatch->forceFill($updates)->save();
        }

        $this->finish($receipt, WebhookReceiptStatus::Processed, $report['error']);
    }

    private function finish(WebhookReceipt $receipt, WebhookReceiptStatus $status, ?string $error): void
    {
        $receipt->forceFill([
            'status' => $status->value,
            'attempts' => $receipt->attempts + 1,
            'processed_at' => CarbonImmutable::now(),
            'error' => $error !== null ? mb_substr($error, 0, 1000) : null,
        ])->save();
    }
}
