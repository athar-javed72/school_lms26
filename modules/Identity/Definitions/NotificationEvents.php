<?php

declare(strict_types=1);

namespace Modules\Identity\Definitions;

use Modules\Identity\Events\NewDeviceSignInDetected;
use Modules\Identity\Events\OtpCodeRequested;
use Modules\Identity\Events\PasswordChanged;
use Modules\Identity\Events\PasswordResetRequested;
use Modules\Identity\Events\TwoFactorReset;
use Modules\Identity\Events\UserAccountLocked;
use Modules\Identity\Events\UserInvited;

/**
 * Identity notification events (DEC-244). Codes are delivered through OtpDelivery by event key.
 * BR-NTF-03: templates never carry passwords, CNIC or B-Form numbers; OTP messages show the code only.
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
                'key' => 'identity.otp_code',
                'event_class' => OtpCodeRequested::class,
                'placeholders' => ['code' => '482913', 'minutes' => '5'],
                'sensitive_placeholders' => ['code'],
                'recipients' => ['user'],
                'channels' => ['sms', 'email'],
                'critical' => true,
                'urgent' => true,
                'identity_critical' => true,
                'templates' => [
                    'sms' => [
                        'en' => ['body' => '{{ code }} is your {{ product }} verification code. It expires in {{ minutes }} minutes. Do not share it.'],
                        'ur' => ['body' => 'آپ کا {{ product }} تصدیقی کوڈ {{ code }} ہے۔ یہ {{ minutes }} منٹ میں ختم ہو جائے گا۔ کسی کو نہ بتائیں۔'],
                    ],
                    'email' => [
                        'en' => [
                            'subject' => 'Your {{ product }} verification code',
                            'body' => "Your verification code is {{ code }}.\n\nIt expires in {{ minutes }} minutes. If you did not request it, you can ignore this email.",
                        ],
                        'ur' => [
                            'subject' => 'آپ کا {{ product }} تصدیقی کوڈ',
                            'body' => "آپ کا تصدیقی کوڈ {{ code }} ہے۔\n\nیہ {{ minutes }} منٹ میں ختم ہو جائے گا۔ اگر آپ نے یہ درخواست نہیں کی تو اس ای میل کو نظر انداز کر دیں۔",
                        ],
                    ],
                ],
            ],
            [
                'key' => 'identity.password_reset',
                'event_class' => PasswordResetRequested::class,
                'placeholders' => ['code' => '482913', 'minutes' => '5'],
                'sensitive_placeholders' => ['code'],
                'recipients' => ['user'],
                'channels' => ['sms', 'email'],
                'critical' => true,
                'urgent' => true,
                'identity_critical' => true,
                'templates' => [
                    'sms' => [
                        'en' => ['body' => '{{ code }} is your {{ product }} password reset code. It expires in {{ minutes }} minutes. Do not share it.'],
                        'ur' => ['body' => 'آپ کا {{ product }} پاس ورڈ ری سیٹ کوڈ {{ code }} ہے۔ یہ {{ minutes }} منٹ میں ختم ہو جائے گا۔ کسی کو نہ بتائیں۔'],
                    ],
                    'email' => [
                        'en' => [
                            'subject' => 'Reset your {{ product }} password',
                            'body' => "Use the code {{ code }} to reset your password.\n\nIt expires in {{ minutes }} minutes. If you did not ask to reset your password, you can ignore this email.",
                        ],
                        'ur' => [
                            'subject' => 'اپنا {{ product }} پاس ورڈ ری سیٹ کریں',
                            'body' => "پاس ورڈ ری سیٹ کرنے کے لیے کوڈ {{ code }} استعمال کریں۔\n\nیہ {{ minutes }} منٹ میں ختم ہو جائے گا۔ اگر آپ نے پاس ورڈ ری سیٹ کرنے کی درخواست نہیں کی تو اس ای میل کو نظر انداز کر دیں۔",
                        ],
                    ],
                ],
            ],
            [
                'key' => 'identity.account_locked',
                'event_class' => UserAccountLocked::class,
                'placeholders' => ['minutes' => '15'],
                'recipients' => ['user'],
                'channels' => ['email'],
                'critical' => true,
                'identity_critical' => true,
                'templates' => [
                    'sms' => [
                        'en' => ['body' => 'Your {{ product }} account was locked for {{ minutes }} minutes after several failed sign-in attempts.'],
                        'ur' => ['body' => 'کئی ناکام لاگ ان کوششوں کے بعد آپ کا {{ product }} اکاؤنٹ {{ minutes }} منٹ کے لیے لاک کر دیا گیا ہے۔'],
                    ],
                    'email' => [
                        'en' => [
                            'subject' => 'Your {{ product }} account was locked',
                            'body' => "We locked your account for {{ minutes }} minutes after several failed sign-in attempts.\n\nIf this was not you, reset your password once the lock ends and tell your school administrator.",
                        ],
                        'ur' => [
                            'subject' => 'آپ کا {{ product }} اکاؤنٹ لاک کر دیا گیا',
                            'body' => "کئی ناکام لاگ ان کوششوں کے بعد ہم نے آپ کا اکاؤنٹ {{ minutes }} منٹ کے لیے لاک کر دیا ہے۔\n\nاگر یہ آپ نہیں تھے تو لاک ختم ہونے پر اپنا پاس ورڈ ری سیٹ کریں اور اپنے اسکول ایڈمنسٹریٹر کو بتائیں۔",
                        ],
                    ],
                ],
            ],
            [
                'key' => 'identity.new_device',
                'event_class' => NewDeviceSignInDetected::class,
                'placeholders' => [],
                'recipients' => ['user'],
                'channels' => ['email'],
                'critical' => true,
                'templates' => [
                    'email' => [
                        'en' => [
                            'subject' => 'New sign-in to your {{ product }} account',
                            'body' => "Your {{ organization_name }} account was just used to sign in from a new device.\n\nIf this was you, no action is needed. If not, change your password now.",
                        ],
                        'ur' => [
                            'subject' => 'آپ کے {{ product }} اکاؤنٹ میں نیا لاگ ان',
                            'body' => "آپ کے {{ organization_name }} اکاؤنٹ میں ابھی ایک نئے آلے سے لاگ ان کیا گیا ہے۔\n\nاگر یہ آپ تھے تو کچھ کرنے کی ضرورت نہیں۔ ورنہ فوراً اپنا پاس ورڈ تبدیل کریں۔",
                        ],
                    ],
                    'in_app' => [
                        'en' => ['title' => 'New sign-in detected', 'body' => 'Your account was used to sign in from a new device.'],
                        'ur' => ['title' => 'نیا لاگ ان', 'body' => 'آپ کے اکاؤنٹ میں ایک نئے آلے سے لاگ ان کیا گیا ہے۔'],
                    ],
                ],
            ],
            [
                'key' => 'identity.two_factor_reset',
                'event_class' => TwoFactorReset::class,
                'placeholders' => [],
                'recipients' => ['user'],
                'channels' => ['email', 'in_app'],
                'critical' => true,
                'templates' => [
                    'email' => [
                        'en' => [
                            'subject' => 'Two-factor sign-in was reset on your {{ product }} account',
                            'body' => "An administrator at {{ organization_name }} reset two-factor sign-in on your account.\n\nSet it up again the next time you sign in. If you did not expect this, contact your school administrator.",
                        ],
                        'ur' => [
                            'subject' => 'آپ کے {{ product }} اکاؤنٹ پر دو مرحلہ تصدیق ری سیٹ کر دی گئی',
                            'body' => "{{ organization_name }} کے ایک ایڈمنسٹریٹر نے آپ کے اکاؤنٹ پر دو مرحلہ تصدیق ری سیٹ کر دی ہے۔\n\nاگلی بار لاگ ان کرتے وقت اسے دوبارہ ترتیب دیں۔ اگر آپ کو اس کی توقع نہیں تھی تو اپنے اسکول ایڈمنسٹریٹر سے رابطہ کریں۔",
                        ],
                    ],
                    'in_app' => [
                        'en' => ['title' => 'Two-factor sign-in was reset', 'body' => 'An administrator reset two-factor sign-in on your account. Set it up again at your next sign-in.'],
                        'ur' => ['title' => 'دو مرحلہ تصدیق ری سیٹ', 'body' => 'ایک ایڈمنسٹریٹر نے آپ کے اکاؤنٹ پر دو مرحلہ تصدیق ری سیٹ کر دی ہے۔ اگلی بار لاگ ان پر اسے دوبارہ ترتیب دیں۔'],
                    ],
                ],
            ],
            [
                'key' => 'identity.password_changed',
                'event_class' => PasswordChanged::class,
                'placeholders' => [],
                'recipients' => ['user'],
                'channels' => ['email'],
                'critical' => true,
                'templates' => [
                    'email' => [
                        'en' => [
                            'subject' => 'Your {{ product }} password was changed',
                            'body' => "The password for your {{ organization_name }} account was just changed.\n\nIf you did not do this, reset your password now and tell your school administrator.",
                        ],
                        'ur' => [
                            'subject' => 'آپ کا {{ product }} پاس ورڈ تبدیل کر دیا گیا',
                            'body' => "آپ کے {{ organization_name }} اکاؤنٹ کا پاس ورڈ ابھی تبدیل کیا گیا ہے۔\n\nاگر یہ آپ نے نہیں کیا تو فوراً اپنا پاس ورڈ ری سیٹ کریں اور اپنے اسکول ایڈمنسٹریٹر کو بتائیں۔",
                        ],
                    ],
                ],
            ],
            [
                'key' => 'identity.user_invited',
                'event_class' => UserInvited::class,
                'placeholders' => [
                    'name' => 'Ayesha Khan',
                    'login_url' => 'https://school.darsora.app/login',
                ],
                'recipients' => ['user'],
                'channels' => ['email', 'in_app'],
                'critical' => false,
                'templates' => [
                    'email' => [
                        'en' => [
                            'subject' => 'Welcome to {{ organization_name }} on {{ product }}',
                            'body' => "Assalam-o-Alaikum {{ name }},\n\nYour staff account at {{ organization_name }} has been created. Sign in or set your password using the forgot-password option at:\n{{ login_url }}",
                        ],
                        'ur' => [
                            'subject' => '{{ product }} پر {{ organization_name }} میں خوش آمدید',
                            'body' => "السلام علیکم {{ name }}،\n\n{{ organization_name }} میں آپ کا اسٹاف اکاؤنٹ بن چکا ہے۔ لاگ ان کرنے یا نیا پاس ورڈ سیٹ کرنے کے لیے درج ذیل لنک استعمال کریں:\n{{ login_url }}",
                        ],
                    ],
                    'in_app' => [
                        'en' => ['title' => 'Account created', 'body' => 'Welcome {{ name }}. Please set your password after signing in.'],
                        'ur' => ['title' => 'اکاؤنٹ بن گیا', 'body' => 'خوش آمدید {{ name }}۔ لاگ ان کے بعد براہ کرم اپنا پاس ورڈ تبدیل کریں۔'],
                    ],
                ],
            ],
        ];
    }
}
