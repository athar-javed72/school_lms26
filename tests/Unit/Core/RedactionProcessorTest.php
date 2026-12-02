<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Modules\Core\Logging\DarsoraJsonFormatter;
use Modules\Core\Logging\RedactionProcessor;
use Modules\Core\Logging\SentryScrubber;
use Monolog\Level;
use Monolog\LogRecord;
use Sentry\Breadcrumb;
use Sentry\Event;
use Sentry\ExceptionDataBag;
use Sentry\UserDataBag;

function makeLogRecord(string $message, array $context = [], array $extra = []): LogRecord
{
    return new LogRecord(
        datetime: new CarbonImmutable('2026-12-01T12:00:00Z'),
        channel: 'app',
        level: Level::Info,
        message: $message,
        context: $context,
        extra: $extra,
    );
}

it('removes every listed sensitive key and nested header without harming safe keys', function (): void {
    $processor = new RedactionProcessor;

    $sensitiveContext = [
        'password' => 'pass_aaaa1111',
        'password_confirmation' => 'pass_aaaa1111',
        'current_password' => 'old_pass_aaaa1111',
        'otp' => '482910',
        'code' => '991122',
        'code_hash' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',
        'two_factor_code' => '445566',
        'token' => 'tok_aaaa1111',
        'token_hash' => 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb',
        'secret' => 'sec_aaaa1111',
        'api_key' => 'key_aaaa1111',
        'authorization' => 'Bearer fake_auth_aaaa1111',
        'cookie' => 'darsora_session=aaaa1111',
        'set-cookie' => 'darsora_session=aaaa1111; HttpOnly; Secure',
        'cnic' => '3520212345673',
        'b_form' => '35202-9876543-1',
        'iban' => 'PK36SCBL0000001123456702',
        'bank_account' => '00112233445566',
        'bank_account_number' => '99887766554433',
        'account_number' => '11223344556677',
        'request_body' => '{"raw":"never_log_aaaa"}',
        'nested' => [
            'headers' => [
                'Authorization' => 'Bearer nested_aaaa1111',
                'Cookie' => 'session=cookie_aaaa',
                'Set-Cookie' => 'session=setcookie_aaaa',
                'X-Api-Key' => 'apikey_aaaa1111',
            ],
        ],
        'error_code' => 'core.validation_failed',
        'status_code' => 422,
        'cnic_last4' => '5673',
    ];

    $processed = $processor(makeLogRecord('User login attempted', $sensitiveContext));

    foreach ([
        'password',
        'password_confirmation',
        'current_password',
        'otp',
        'code',
        'code_hash',
        'two_factor_code',
        'token',
        'token_hash',
        'secret',
        'api_key',
        'authorization',
        'cookie',
        'set-cookie',
        'cnic',
        'b_form',
        'iban',
        'bank_account',
        'bank_account_number',
        'account_number',
        'request_body',
    ] as $key) {
        expect($processed->context[$key])->toBe('[REDACTED]');
    }

    expect($processed->context['nested']['headers']['Authorization'])->toBe('[REDACTED]')
        ->and($processed->context['nested']['headers']['Cookie'])->toBe('[REDACTED]')
        ->and($processed->context['nested']['headers']['Set-Cookie'])->toBe('[REDACTED]')
        ->and($processed->context['nested']['headers']['X-Api-Key'])->toBe('[REDACTED]')
        ->and($processed->context['error_code'])->toBe('core.validation_failed')
        ->and($processed->context['status_code'])->toBe(422)
        ->and($processed->context['cnic_last4'])->toBe('5673');

    $serialized = json_encode($processed->context, JSON_THROW_ON_ERROR);
    foreach ([
        'pass_aaaa1111',
        'old_pass_aaaa1111',
        '482910',
        '991122',
        'tok_aaaa1111',
        'sec_aaaa1111',
        'key_aaaa1111',
        'fake_auth_aaaa1111',
        'aaaa1111',
        '3520212345673',
        '35202-9876543-1',
        'PK36SCBL0000001123456702',
        '00112233445566',
        '99887766554433',
        '11223344556677',
        'never_log_aaaa',
        'nested_aaaa1111',
        'cookie_aaaa',
        'apikey_aaaa1111',
    ] as $secretValue) {
        expect($serialized)->not->toContain($secretValue);
    }
});

it('masks Luhn-valid card numbers and removes formatted CNIC, IBAN, and inline secrets in log messages', function (): void {
    $processor = new RedactionProcessor;

    $luhnCard16 = '4111111111111111';
    $luhnCardDashed = '5500-0000-0000-0004';
    $nonLuhnNumber = '1234567890123456'; // fails Luhn
    $formattedCnic = '35202-1234567-3';
    $iban = 'PK36SCBL0000001123456702';
    $spacedIban = 'PK36 SCBL 0000 0011 2345 6702';

    $record = makeLogRecord(
        "Card {$luhnCard16} dashed {$luhnCardDashed} ref {$nonLuhnNumber} cnic {$formattedCnic} iban {$iban} spaced {$spacedIban} NEXT Bearer bearer_aaaa1111",
        [
            'note' => 'password=pass_inline_aaaa mysql://appuser:db_aaaa1111@db/darsora',
        ],
    );

    $processed = $processor($record);

    expect($processed->message)
        ->not->toContain($luhnCard16)
        ->not->toContain($luhnCardDashed)
        ->toContain('************1111')
        ->toContain('************0004')
        ->toContain($nonLuhnNumber)
        ->not->toContain($formattedCnic)
        ->not->toContain($iban)
        ->not->toContain($spacedIban)
        ->toContain('NEXT')
        ->not->toContain('bearer_aaaa1111');

    expect((string) $processed->context['note'])
        ->not->toContain('pass_inline_aaaa')
        ->not->toContain('db_aaaa1111');
});

it('formats logs as valid JSON and scrubs exception messages via DarsoraJsonFormatter', function (): void {
    $formatter = new DarsoraJsonFormatter;
    $processor = new RedactionProcessor;

    $record = $processor(makeLogRecord(
        'Integration failed',
        [
            'exception' => new RuntimeException('Gateway rejected Bearer jwt_aaaa1111 for cnic 35202-1234567-3'),
        ],
        [
            'correlation_id' => '01JTESTCORRELATION00000001',
            'organization_id' => 42,
        ],
    ));

    $jsonLine = $formatter->format($record);
    $decoded = json_decode($jsonLine, true, 512, JSON_THROW_ON_ERROR);

    expect($jsonLine)
        ->not->toContain('jwt_aaaa1111')
        ->not->toContain('35202-1234567-3');

    expect($decoded['extra']['correlation_id'])->toBe('01JTESTCORRELATION00000001')
        ->and($decoded['extra']['organization_id'])->toBe(42);
});

it('scrubs Sentry events with the same redaction rules and strips user PII and request bodies', function (): void {
    $event = Event::createEvent();
    $event->setMessage('Auth error with Bearer sentry_aaaa1111 and CNIC 35202-1234567-3');
    $event->setTags(['token' => 'tag_aaaa1111', 'portal' => 'app']);
    $event->setExtra(['password' => 'pass_aaaa1111', 'cnic' => '3520212345673', 'iban' => 'PK36SCBL0000001123456702']);
    $event->setRequest([
        'url' => 'https://cityschool.darsora.test/login?token=url_aaaa1111',
        'data' => ['password' => 'body_aaaa1111'],
        'headers' => ['authorization' => 'Bearer hdr_aaaa1111', 'cookie' => 'sess=aaaa'],
    ]);
    $event->setUser(new UserDataBag(id: 99, email: 'admin@school.test', ipAddress: '198.51.100.1', username: 'admin'));
    $event->setExceptions([new ExceptionDataBag(new RuntimeException('Failed for IBAN PK36SCBL0000001123456702'))]);
    $event->setBreadcrumb([
        new Breadcrumb(Breadcrumb::LEVEL_INFO, Breadcrumb::TYPE_DEFAULT, 'auth', 'otp=654321', ['cnic' => '3520212345673']),
    ]);

    $scrubbed = SentryScrubber::beforeSend($event);

    expect($scrubbed->getMessage())->not->toContain('sentry_aaaa1111')->not->toContain('35202-1234567-3')
        ->and($scrubbed->getTags()['token'])->toBe('[REDACTED]')
        ->and($scrubbed->getTags()['portal'])->toBe('app')
        ->and($scrubbed->getExtra()['password'])->toBe('[REDACTED]')
        ->and($scrubbed->getExtra()['cnic'])->toBe('[REDACTED]')
        ->and($scrubbed->getExtra()['iban'])->toBe('[REDACTED]')
        ->and($scrubbed->getRequest())->not->toHaveKey('data')
        ->and($scrubbed->getRequest()['headers']['authorization'])->toBe('[REDACTED]')
        ->and($scrubbed->getRequest()['headers']['cookie'])->toBe('[REDACTED]')
        ->and((string) $scrubbed->getRequest()['url'])->not->toContain('url_aaaa1111')
        ->and($scrubbed->getUser()?->getId())->toBe(99)
        ->and($scrubbed->getUser()?->getEmail())->toBeNull()
        ->and($scrubbed->getUser()?->getUsername())->toBeNull()
        ->and($scrubbed->getUser()?->getIpAddress())->toBeNull()
        ->and($scrubbed->getExceptions()[0]->getValue())->not->toContain('PK36SCBL0000001123456702')
        ->and((string) $scrubbed->getBreadcrumbs()[0]->getMessage())->not->toContain('654321')
        ->and($scrubbed->getBreadcrumbs()[0]->getMetadata()['cnic'])->toBe('[REDACTED]');
});
