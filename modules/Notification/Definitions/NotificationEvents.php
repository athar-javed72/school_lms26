<?php

declare(strict_types=1);

namespace Modules\Notification\Definitions;

use Modules\Notification\Events\SmsCreditThresholdReached;

/**
 * Notification module's own events (DEC-244).
 */
final class NotificationEvents
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            [
                'key' => 'notification.sms_credit_threshold_reached',
                'event_class' => SmsCreditThresholdReached::class,
                'placeholders' => ['percent' => '80', 'used' => '4000', 'limit' => '5000'],
                'recipients' => ['organization_owners'],
                'channels' => ['in_app', 'email'],
                'critical' => true,
                'templates' => [
                    'in_app' => [
                        'en' => ['title' => 'SMS credits at {{ percent }}%', 'body' => '{{ organization_name }} has used {{ used }} of {{ limit }} SMS credits this month.'],
                        'ur' => ['title' => 'ایس ایم ایس کریڈٹ {{ percent }}% استعمال', 'body' => '{{ organization_name }} نے اس ماہ {{ limit }} میں سے {{ used }} ایس ایم ایس کریڈٹ استعمال کر لیے ہیں۔'],
                    ],
                    'email' => [
                        'en' => [
                            'subject' => '{{ organization_name }} has used {{ percent }}% of its SMS credits',
                            'body' => "{{ organization_name }} has used {{ used }} of {{ limit }} SMS credits this month.\n\nWhen credits run out, only urgent messages such as sign-in codes are sent until next month or until the plan is upgraded.",
                        ],
                        'ur' => [
                            'subject' => '{{ organization_name }} نے اپنے ایس ایم ایس کریڈٹ کا {{ percent }}% استعمال کر لیا',
                            'body' => "{{ organization_name }} نے اس ماہ {{ limit }} میں سے {{ used }} ایس ایم ایس کریڈٹ استعمال کر لیے ہیں۔\n\nکریڈٹ ختم ہونے پر اگلے ماہ یا پلان اپ گریڈ ہونے تک صرف فوری پیغامات جیسے لاگ ان کوڈ بھیجے جائیں گے۔",
                        ],
                    ],
                ],
            ],
            [
                // SCR-NTF-009: recipients and channels come from each broadcast's audience, never from resolvers.
                'key' => 'notification.broadcast',
                'placeholders' => [
                    'title' => 'School closed tomorrow',
                    'title_ur' => 'کل اسکول بند رہے گا',
                    'message' => 'The school will remain closed tomorrow due to weather.',
                    'message_ur' => 'موسم کی وجہ سے کل اسکول بند رہے گا۔',
                ],
                'recipients' => [],
                'channels' => ['in_app'],
                'templates' => [
                    'sms' => [
                        'en' => ['body' => '{{ message }}'],
                        'ur' => ['body' => '{{ message_ur }}'],
                    ],
                    'email' => [
                        'en' => ['subject' => '{{ title }}', 'body' => '{{ message }}'],
                        'ur' => ['subject' => '{{ title_ur }}', 'body' => '{{ message_ur }}'],
                    ],
                    'in_app' => [
                        'en' => ['title' => '{{ title }}', 'body' => '{{ message }}'],
                        'ur' => ['title' => '{{ title_ur }}', 'body' => '{{ message_ur }}'],
                    ],
                ],
            ],
        ];
    }
}
