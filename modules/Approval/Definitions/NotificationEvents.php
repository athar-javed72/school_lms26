<?php

declare(strict_types=1);

namespace Modules\Approval\Definitions;

use Modules\Approval\Events\ApprovalDigestQueued;
use Modules\Approval\Events\ApprovalRequestApplyFailed;
use Modules\Approval\Events\ApprovalRequestApproved;
use Modules\Approval\Events\ApprovalRequestRejected;
use Modules\Approval\Events\ApprovalRequestReturned;
use Modules\Approval\Events\ApprovalRequestSubmitted;
use Modules\Approval\Events\ApprovalStepDecided;

/**
 * Approval notification events (DEC-244). Placeholders come from DescribesRequestForNotifications.
 */
final class NotificationEvents
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function definitions(): array
    {
        $request = [
            'request_no' => 'APR-2026-000123',
            'title' => 'Fee waiver for Ali Raza',
            'request_type' => 'fee_waiver',
            'requester_name' => 'Ayesha Khan',
            'url' => '/approvals/requests/01JF0000000000000000000000',
        ];

        return [
            [
                'key' => 'approval.request_submitted',
                'event_class' => ApprovalRequestSubmitted::class,
                'placeholders' => $request,
                'recipients' => ['approval_step_assignees'],
                'channels' => ['in_app', 'email'],
                'templates' => [
                    'in_app' => [
                        'en' => ['title' => 'Approval needed: {{ request_no }}', 'body' => '{{ requester_name }} submitted "{{ title }}" for your approval.'],
                        'ur' => ['title' => 'منظوری درکار: {{ request_no }}', 'body' => '{{ requester_name }} نے "{{ title }}" آپ کی منظوری کے لیے بھیجی ہے۔'],
                    ],
                    'email' => [
                        'en' => [
                            'subject' => 'Approval needed: {{ title }} ({{ request_no }})',
                            'body' => "{{ requester_name }} submitted \"{{ title }}\" ({{ request_no }}) and it is waiting for your approval.\n\nOpen the request to review and decide.",
                        ],
                        'ur' => [
                            'subject' => 'منظوری درکار: {{ title }} ({{ request_no }})',
                            'body' => "{{ requester_name }} نے \"{{ title }}\" ({{ request_no }}) جمع کروائی ہے جو آپ کی منظوری کی منتظر ہے۔\n\nجائزہ لینے اور فیصلہ کرنے کے لیے درخواست کھولیں۔",
                        ],
                    ],
                ],
            ],
            [
                'key' => 'approval.step_decided',
                'event_class' => ApprovalStepDecided::class,
                'placeholders' => $request,
                'recipients' => ['approval_step_assignees'],
                'channels' => ['in_app'],
                'templates' => [
                    'in_app' => [
                        'en' => ['title' => 'Your approval is needed: {{ request_no }}', 'body' => '"{{ title }}" passed the previous step and is now waiting for you.'],
                        'ur' => ['title' => 'آپ کی منظوری درکار: {{ request_no }}', 'body' => '"{{ title }}" پچھلا مرحلہ مکمل کر چکی ہے اور اب آپ کی منتظر ہے۔'],
                    ],
                ],
            ],
            [
                'key' => 'approval.request_decided',
                'event_class' => ApprovalRequestApproved::class,
                'event_classes' => [ApprovalRequestRejected::class, ApprovalRequestReturned::class],
                'placeholders' => [...$request, 'decision' => 'approved', 'decision_ur' => 'منظور کر لی گئی'],
                'recipients' => ['approval_requester'],
                'channels' => ['in_app', 'email'],
                'templates' => [
                    'in_app' => [
                        'en' => ['title' => 'Request {{ decision }}: {{ request_no }}', 'body' => 'Your request "{{ title }}" was {{ decision }}.'],
                        'ur' => ['title' => 'درخواست {{ decision_ur }}: {{ request_no }}', 'body' => 'آپ کی درخواست "{{ title }}" {{ decision_ur }}۔'],
                    ],
                    'email' => [
                        'en' => [
                            'subject' => 'Your request {{ request_no }} was {{ decision }}',
                            'body' => "Your request \"{{ title }}\" ({{ request_no }}) was {{ decision }}.\n\nOpen the request to see the comments.",
                        ],
                        'ur' => [
                            'subject' => 'آپ کی درخواست {{ request_no }} {{ decision_ur }}',
                            'body' => "آپ کی درخواست \"{{ title }}\" ({{ request_no }}) {{ decision_ur }}۔\n\nتبصرے دیکھنے کے لیے درخواست کھولیں۔",
                        ],
                    ],
                ],
            ],
            [
                'key' => 'approval.request_apply_failed',
                'event_class' => ApprovalRequestApplyFailed::class,
                'placeholders' => $request,
                'recipients' => ['approval_requester'],
                'channels' => ['in_app', 'email'],
                'templates' => [
                    'in_app' => [
                        'en' => ['title' => 'Approved change could not be applied: {{ request_no }}', 'body' => '"{{ title }}" was approved but the change could not be applied. Your administrator has been alerted.'],
                        'ur' => ['title' => 'منظور شدہ تبدیلی لاگو نہ ہو سکی: {{ request_no }}', 'body' => '"{{ title }}" منظور ہو گئی تھی لیکن تبدیلی لاگو نہ ہو سکی۔ آپ کے ایڈمنسٹریٹر کو آگاہ کر دیا گیا ہے۔'],
                    ],
                    'email' => [
                        'en' => [
                            'subject' => 'Approved change could not be applied ({{ request_no }})',
                            'body' => "Your request \"{{ title }}\" ({{ request_no }}) was approved, but the change could not be applied.\n\nOpen the request for details or contact your administrator.",
                        ],
                        'ur' => [
                            'subject' => 'منظور شدہ تبدیلی لاگو نہ ہو سکی ({{ request_no }})',
                            'body' => "آپ کی درخواست \"{{ title }}\" ({{ request_no }}) منظور ہو گئی تھی لیکن تبدیلی لاگو نہ ہو سکی۔\n\nتفصیل کے لیے درخواست کھولیں یا اپنے ایڈمنسٹریٹر سے رابطہ کریں۔",
                        ],
                    ],
                ],
            ],
            [
                'key' => 'approval.daily_digest',
                'event_class' => ApprovalDigestQueued::class,
                'placeholders' => ['count' => '4', 'url' => '/approvals/inbox'],
                'recipients' => ['user'],
                'channels' => ['in_app'],
                'templates' => [
                    'in_app' => [
                        'en' => ['title' => 'Approvals waiting for you', 'body' => 'You have {{ count }} approval requests waiting for your decision.'],
                        'ur' => ['title' => 'آپ کی منتظر منظوریاں', 'body' => 'آپ کے فیصلے کے لیے {{ count }} منظوری کی درخواستیں منتظر ہیں۔'],
                    ],
                ],
            ],
        ];
    }
}
