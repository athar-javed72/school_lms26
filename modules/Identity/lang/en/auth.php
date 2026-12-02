<?php

declare(strict_types=1);

return [
    'failed' => 'These credentials do not match our records.',
    'locked' => 'Your account is temporarily locked. Try again in :minutes minutes.',
    'tenant_mismatch' => 'You have been signed out because this organization does not match your account.',

    'login' => [
        'title' => 'Sign in',
        'heading' => 'Sign in to your account',
        'identifier' => 'Email, mobile or username',
        'password' => 'Password',
        'remember' => 'Remember me',
        'submit' => 'Sign in',
        'forgot' => 'Forgot password?',
        'first_time' => 'First time? Get a code',
    ],

    'otp' => [
        'request_title' => 'Get activation code',
        'request_heading' => 'Request a one-time code',
        'request_help' => 'Enter the mobile number or email registered on your account. We will send a code if it exists.',
        'verify_title' => 'Enter code',
        'verify_heading' => 'Set your password',
        'destination' => 'Mobile or email',
        'code' => '6-digit code',
        'new_password' => 'New password',
        'confirm_password' => 'Confirm password',
        'send' => 'Send code',
        'activate' => 'Activate account',
        'login_after' => 'Sign me in after activation',
        'sent' => 'If an account exists for that contact, a code has been sent.',
        'invalid' => 'The code is invalid or has expired.',
        'activated' => 'Your password has been set. You can sign in now.',
    ],

    'password_reset' => [
        'request_title' => 'Forgot password',
        'request_heading' => 'Reset your password',
        'reset_title' => 'Choose a new password',
        'reset_heading' => 'Create a new password',
        'send' => 'Send reset link',
        'submit' => 'Update password',
        'sent' => 'If an account exists for that identifier, reset instructions have been sent.',
        'invalid' => 'This reset link is invalid or has expired.',
        'done' => 'Your password has been updated.',
    ],

    'password' => [
        'current_invalid' => 'The current password is incorrect.',
    ],

    'two_factor' => [
        'challenge_title' => 'Two-factor authentication',
        'challenge_heading' => 'Enter your authentication code',
        'code' => 'Authentication code',
        'recovery_code' => 'Recovery code',
        'verify' => 'Verify',
        'invalid' => 'The code is invalid.',
    ],
];
