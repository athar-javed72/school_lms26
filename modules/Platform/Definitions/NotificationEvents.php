<?php

declare(strict_types=1);

namespace Modules\Platform\Definitions;

use Modules\Platform\Events\OwnerInvitationIssued;
use Modules\Platform\Events\SupportAccessRequested;

/**
 * Platform notification events (DEC-244). BR-NTF-03: the invitation carries the activation code only.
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
                'key' => 'platform.owner_invitation',
                'event_class' => OwnerInvitationIssued::class,
                'placeholders' => ['code' => '482913', 'minutes' => '5', 'link' => 'https://school.darsora.pk/otp'],
                'sensitive_placeholders' => ['code'],
                'recipients' => ['user'],
                'channels' => ['email', 'sms'],
                'critical' => true,
                'urgent' => true,
                'identity_critical' => true,
                'templates' => [
                    'sms' => [
                        'en' => ['body' => 'Welcome to {{ product }}. Your activation code for {{ organization_name }} is {{ code }}. It expires in {{ minutes }} minutes.'],
                        'ur' => ['body' => '{{ product }} میں خوش آمدید۔ {{ organization_name }} کے لیے آپ کا ایکٹیویشن کوڈ {{ code }} ہے۔ یہ {{ minutes }} منٹ میں ختم ہو جائے گا۔'],
                    ],
                    'email' => [
                        'en' => [
                            'subject' => 'Activate your {{ organization_name }} account on {{ product }}',
                            'body' => "You have been invited to manage {{ organization_name }} on {{ product }}.\n\nYour activation code is {{ code }}. It expires in {{ minutes }} minutes.\n\nEnter it at {{ link }} to set your password.",
                            'url' => '{{ link }}',
                        ],
                        'ur' => [
                            'subject' => '{{ product }} پر اپنا {{ organization_name }} اکاؤنٹ فعال کریں',
                            'body' => "آپ کو {{ product }} پر {{ organization_name }} کے انتظام کے لیے مدعو کیا گیا ہے۔\n\nآپ کا ایکٹیویشن کوڈ {{ code }} ہے۔ یہ {{ minutes }} منٹ میں ختم ہو جائے گا۔\n\nاپنا پاس ورڈ مقرر کرنے کے لیے اسے {{ link }} پر درج کریں۔",
                            'url' => '{{ link }}',
                        ],
                    ],
                ],
            ],
            [
                'key' => 'platform.support_access_requested',
                'event_class' => SupportAccessRequested::class,
                'placeholders' => ['hours' => '2'],
                'recipients' => ['user'],
                'channels' => ['in_app', 'email'],
                'templates' => [
                    'email' => [
                        'en' => [
                            'subject' => '{{ product }} support asked to access your account',
                            'body' => "{{ product }} support has asked for {{ hours }} hours of access to your {{ organization_name }} account to help with a support request.\n\nSign in to approve or decline. Support cannot see your account until you approve.",
                        ],
                        'ur' => [
                            'subject' => '{{ product }} سپورٹ نے آپ کے اکاؤنٹ تک رسائی مانگی ہے',
                            'body' => "{{ product }} سپورٹ نے ایک سپورٹ درخواست میں مدد کے لیے آپ کے {{ organization_name }} اکاؤنٹ تک {{ hours }} گھنٹے کی رسائی مانگی ہے۔\n\nمنظور یا مسترد کرنے کے لیے لاگ ان کریں۔ آپ کی منظوری کے بغیر سپورٹ آپ کا اکاؤنٹ نہیں دیکھ سکتی۔",
                        ],
                    ],
                    'in_app' => [
                        'en' => ['title' => 'Support access requested', 'body' => '{{ product }} support asked for {{ hours }} hours of access to your account.'],
                        'ur' => ['title' => 'سپورٹ رسائی کی درخواست', 'body' => '{{ product }} سپورٹ نے آپ کے اکاؤنٹ تک {{ hours }} گھنٹے کی رسائی مانگی ہے۔'],
                    ],
                ],
            ],
        ];
    }
}
