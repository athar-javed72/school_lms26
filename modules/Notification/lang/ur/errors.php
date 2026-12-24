<?php

declare(strict_types=1);

return [
    'template_not_found' => 'اس واقعے کا اس چینل کے لیے کوئی سانچہ نہیں۔',
    'template_body_required' => ':locale پیغام خالی نہیں ہو سکتا۔',
    'template_unknown_placeholder' => 'نامعلوم متغیرات: :placeholders۔ صرف اس واقعے کے لیے درج متغیرات استعمال کریں۔',
    'template_placeholder_required' => '{{ :placeholder }} متغیر اس پیغام میں رہنا ضروری ہے؛ اس کے بغیر پیغام وصول کنندہ کے کسی کام کا نہیں۔',
    'event_not_found' => 'یہ اطلاعی واقعہ درج نہیں۔',
    'rule_not_editable' => 'اس واقعے کے وصول کنندگان اور چینل ہر بار بھیجتے وقت منتخب کیے جاتے ہیں۔',
    'rule_channels_required' => 'کم از کم ایک چینل منتخب کریں۔',
    'rule_recipients_required' => 'کم از کم ایک وصول کنندہ گروپ منتخب کریں۔',
    'provider_driver_invalid' => 'یہ ڈرائیور یہاں دستیاب نہیں۔',
    'provider_url_required' => 'اسناد میں فراہم کنندہ کے API کا درست HTTPS "url" شامل ہونا ضروری ہے۔',
    'provider_redirect_blocked' => 'سیکیورٹی وجوہات کی بنا پر فراہم کنندہ کے ری ڈائریکٹ کی اجازت نہیں ہے۔',
    'provider_credentials_json' => 'اسناد JSON آبجیکٹ ہونی چاہئیں، مثلاً {"url": "https://…", "auth": {…}}۔',
    'provider_test_no_mobile' => 'پہلے اپنے پروفائل میں موبائل نمبر شامل کریں؛ آزمائشی پیغام صرف آپ کے اپنے نمبر پر بھیجا جاتا ہے۔',
    'provider_test_throttled' => 'بہت زیادہ آزمائشی پیغامات۔ ایک منٹ بعد دوبارہ کوشش کریں۔',
    'resend_not_failed' => 'صرف ناکام پیغامات دوبارہ بھیجے جا سکتے ہیں۔',
    'resend_sensitive' => 'اس پیغام میں یک وقتی کوڈ تھا اس لیے دوبارہ نہیں بھیجا جا سکتا۔ وصول کنندہ نیا کوڈ طلب کرے۔',
    'resend_no_credits' => 'اس مہینے کی ایس ایم ایس حد پوری ہو چکی ہے۔',
    'broadcast_no_recipients' => 'اس انتخاب سے کوئی فعال عملہ مطابقت نہیں رکھتا۔',
    'broadcast_credits_exceeded' => 'اس پیغام کے لیے تقریباً :segments ایس ایم ایس حصے درکار ہیں جبکہ اس مہینے صرف :remaining باقی ہیں۔ ایس ایم ایس چینل ہٹائیں یا وصول کنندگان کم کریں۔',
    'broadcast_channels_required' => 'کم از کم ایک چینل منتخب کریں۔',
    'broadcast_branch_required' => 'شاخ منتخب کریں؛ آپ صرف اپنی زیرِ انتظام شاخوں کو پیغام بھیج سکتے ہیں۔',
];
