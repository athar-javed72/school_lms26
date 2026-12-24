<?php

declare(strict_types=1);

use Modules\Core\Adapters\Dns\FakeDnsResolver;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Services\OutboundUrlGuard;

it('allows https on port 443 for a host resolving only to public IPv4 or IPv6 addresses', function (): void {
    $dns = app(FakeDnsResolver::class);
    $dns->set('sms.example.pk', ['93.184.216.34']);
    $dns->set('v6.example.pk', ['2606:2800:220:1:248:1893:25c8:1946']);

    $guard = app(OutboundUrlGuard::class);

    $v4 = $guard->validate('https://sms.example.pk/api/send');
    expect($v4->scheme)->toBe('https')
        ->and($v4->host)->toBe('sms.example.pk')
        ->and($v4->port)->toBe(443)
        ->and($v4->resolvedIp)->toBe('93.184.216.34')
        ->and($v4->curlResolveEntry())->toBe('sms.example.pk:443:93.184.216.34');

    $v6 = $guard->validate('https://v6.example.pk/api/send');
    expect($v6->resolvedIp)->toBe('2606:2800:220:1:248:1893:25c8:1946')
        ->and($v6->curlResolveEntry())->toBe('v6.example.pk:443:[2606:2800:220:1:248:1893:25c8:1946]');
});

it('refuses http scheme by default and refuses http in production even when allow_insecure is true', function (): void {
    $dns = app(FakeDnsResolver::class)->set('sms.example.pk', ['93.184.216.34']);
    $guard = app(OutboundUrlGuard::class);

    config(['security.outbound.allow_insecure' => false, 'security.outbound.allowed_ports' => [80, 443]]);
    expect(static fn () => $guard->validate('http://sms.example.pk/send'))
        ->toThrow(DomainRuleViolation::class);

    $originalEnv = app()->environment();
    app()->detectEnvironment(static fn (): string => 'production');
    try {
        config(['security.outbound.allow_insecure' => true, 'security.outbound.allowed_ports' => [80, 443, 8025]]);

        expect(static fn () => $guard->validate('http://sms.example.pk/send'))
            ->toThrow(DomainRuleViolation::class);
        expect(static fn () => $guard->validate('http://127.0.0.1:8025/send'))
            ->toThrow(DomainRuleViolation::class);
    } finally {
        app()->detectEnvironment(static fn (): string => $originalEnv);
    }
});

it('allows http://127.0.0.1 on an allowlisted port only when allow_insecure is true in local or testing', function (): void {
    $guard = app(OutboundUrlGuard::class);

    config(['security.outbound.allow_insecure' => false, 'security.outbound.allowed_ports' => [443, 8025]]);
    expect(static fn () => $guard->validate('http://127.0.0.1:8025/send'))
        ->toThrow(DomainRuleViolation::class);

    config(['security.outbound.allow_insecure' => true, 'security.outbound.allowed_ports' => [443, 8025]]);
    $vetted = $guard->validate('http://127.0.0.1:8025/send');
    expect($vetted->resolvedIp)->toBe('127.0.0.1')
        ->and($vetted->port)->toBe(8025)
        ->and($vetted->curlResolveEntry())->toBe('127.0.0.1:8025:127.0.0.1');
});

it('refuses non-443 ports, non-https schemes, userinfo, and backslashes', function (string $url): void {
    app(FakeDnsResolver::class)->set('sms.example.pk', ['93.184.216.34']);
    config(['security.outbound.allow_insecure' => false, 'security.outbound.allowed_ports' => [443]]);

    $guard = app(OutboundUrlGuard::class);

    expect(static fn () => $guard->validate($url))
        ->toThrow(DomainRuleViolation::class);
})->with([
    'port 8443' => ['https://sms.example.pk:8443/send'],
    'port 80' => ['https://sms.example.pk:80/send'],
    'port 3306' => ['https://sms.example.pk:3306/send'],
    'ftp scheme' => ['ftp://sms.example.pk/send'],
    'file scheme' => ['file:///etc/passwd'],
    'gopher scheme' => ['gopher://sms.example.pk/1'],
    'userinfo' => ['https://user:pass@sms.example.pk/send'],
    'backslash confusion' => ['https://sms.example.pk\\@127.0.0.1/send'],
]);

it('refuses IP literals directly including alternate encodings and reserved hostnames', function (string $url): void {
    config(['security.outbound.allow_insecure' => false, 'security.outbound.allowed_ports' => [443]]);
    $guard = app(OutboundUrlGuard::class);

    expect(static fn () => $guard->validate($url))
        ->toThrow(DomainRuleViolation::class);
})->with([
    'public literal' => ['https://93.184.216.34/send'],
    'loopback' => ['https://127.0.0.1/send'],
    'private 10/8' => ['https://10.0.0.1/send'],
    'private 172.16/12' => ['https://172.16.0.1/send'],
    'private 192.168/16' => ['https://192.168.1.1/send'],
    'metadata link-local' => ['https://169.254.169.254/latest/meta-data/'],
    'cgnat' => ['https://100.64.0.1/send'],
    'ipv6 loopback' => ['https://[::1]/send'],
    'ipv6 ula' => ['https://[fc00::1]/send'],
    'ipv6 ula fd' => ['https://[fd12:3456::1]/send'],
    'ipv6 link-local' => ['https://[fe80::1]/send'],
    'decimal ipv4' => ['https://2130706433/send'],
    'hex ipv4' => ['https://0x7f000001/send'],
    'short ipv4' => ['https://127.1/send'],
    'localhost' => ['https://localhost/send'],
    'sub localhost' => ['https://redis.localhost/send'],
]);

it('refuses hostnames that do not resolve or resolve to any reserved or private address', function (array $ips, string $expectedCode): void {
    config(['security.outbound.allow_insecure' => false, 'security.outbound.allowed_ports' => [443]]);
    app(FakeDnsResolver::class)->set('target.sms.test', $ips);

    $guard = app(OutboundUrlGuard::class);

    try {
        $guard->validate('https://target.sms.test/send');
        $this->fail('Expected DomainRuleViolation was not thrown.');
    } catch (DomainRuleViolation $violation) {
        expect($violation->errorCode())->toBe($expectedCode);
        expect(__($violation->translationKey(), $violation->context(), 'en'))->not->toStartWith('core::errors.');
        expect(__($violation->translationKey(), $violation->context(), 'ur'))->not->toStartWith('core::errors.');
    }
})->with([
    'unresolvable' => [[], 'core.outbound_url_unresolved'],
    'loopback' => [['127.0.0.1'], 'core.outbound_url_reserved_ip'],
    'private 10/8' => [['10.1.2.3'], 'core.outbound_url_reserved_ip'],
    'private 172.16/12' => [['172.16.0.10'], 'core.outbound_url_reserved_ip'],
    'private 172.31/16' => [['172.31.255.254'], 'core.outbound_url_reserved_ip'],
    'private 192.168/16' => [['192.168.10.20'], 'core.outbound_url_reserved_ip'],
    'link-local metadata' => [['169.254.169.254'], 'core.outbound_url_reserved_ip'],
    'cgnat' => [['100.64.0.1'], 'core.outbound_url_reserved_ip'],
    'unspecified v4' => [['0.0.0.0'], 'core.outbound_url_reserved_ip'],
    'multicast v4' => [['224.0.0.1'], 'core.outbound_url_reserved_ip'],
    'broadcast' => [['255.255.255.255'], 'core.outbound_url_reserved_ip'],
    'test-net doc' => [['203.0.113.10'], 'core.outbound_url_reserved_ip'],
    'ipv6 loopback' => [['::1'], 'core.outbound_url_reserved_ip'],
    'ipv6 unspecified' => [['::'], 'core.outbound_url_reserved_ip'],
    'ipv6 ula fc' => [['fc00::1'], 'core.outbound_url_reserved_ip'],
    'ipv6 ula fd' => [['fd00::1'], 'core.outbound_url_reserved_ip'],
    'ipv6 link-local' => [['fe80::1'], 'core.outbound_url_reserved_ip'],
    'ipv6 multicast' => [['ff02::1'], 'core.outbound_url_reserved_ip'],
    'ipv4-mapped loopback' => [['::ffff:127.0.0.1'], 'core.outbound_url_reserved_ip'],
    'ipv4-mapped metadata' => [['::ffff:169.254.169.254'], 'core.outbound_url_reserved_ip'],
    'nat64 metadata' => [['64:ff9b::169.254.169.254'], 'core.outbound_url_reserved_ip'],
    'ipv6 doc' => [['2001:db8::1'], 'core.outbound_url_reserved_ip'],
    'mixed public and private' => [['93.184.216.34', '10.0.0.5'], 'core.outbound_url_reserved_ip'],
]);
