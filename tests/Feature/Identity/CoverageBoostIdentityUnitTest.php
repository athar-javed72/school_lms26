<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Identity\Enums\OtpChannel;
use Modules\Identity\Models\User;
use Modules\Identity\Notifications\PasswordResetMail;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('localizes OTP channel enum labels', function (): void {
    expect(OtpChannel::cases())->toHaveCount(2)
        ->and(OtpChannel::Email->value)->toBe('email')
        ->and(OtpChannel::Sms->value)->toBe('sms')
        ->and(OtpChannel::Email->label())->toBe(__('identity::enums.otp_channel.email'));
});

it('renders password reset mailable envelope and content bindings', function (): void {
    $user = User::factory()->platformUser()->create();

    $mailable = new PasswordResetMail($user, 'https://platform.darsora.test/reset/abc');
    $envelope = $mailable->envelope();
    $content = $mailable->content();

    expect($envelope->subject)->toBe(__('identity::mail.password_reset.subject', [
        'product' => config('darsora.product_name'),
    ]))
        ->and($content->markdown)->toBe('identity::mail.password-reset')
        ->and($content->with['user']->is($user))->toBeTrue()
        ->and($content->with['resetUrl'])->toBe('https://platform.darsora.test/reset/abc');
});
