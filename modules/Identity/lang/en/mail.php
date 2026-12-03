<?php

declare(strict_types=1);

return [
    'otp' => [
        'subject' => ':product security code',
        'heading' => ':purpose code',
        'body' => 'Use this code within :minutes minutes. Do not share it with anyone.',
        'footer' => 'If you did not request this, you can ignore this email.',
    ],
    'password_reset' => [
        'subject' => 'Reset your :product password',
        'heading' => 'Password reset',
        'body' => 'Use the button below within :minutes minutes to set a new password.',
        'action' => 'Reset password',
        'footer' => 'If you did not request a reset, you can ignore this email.',
    ],
    'password_changed' => [
        'subject' => 'Your :product password was changed',
        'heading' => 'Password changed',
        'body' => 'Your password was changed. If you did not make this change, reset your password immediately and contact support.',
        'footer' => 'This is a security notice from :product.',
    ],
];
