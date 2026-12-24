<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use Modules\Core\Contracts\DnsResolver;
use Modules\Core\Data\VettedOutboundUrl;
use Modules\Core\Exceptions\DomainRuleViolation;

/**
 * Guards every tenant- or admin-configured outbound URL against SSRF (Master §12).
 *
 * Enforces HTTPS (unless allow_insecure is enabled in local/testing), an allowlisted port,
 * rejects IP literals (except 127.0.0.1 under allow_insecure in local/testing), resolves A/AAAA
 * records and rejects any reserved/private/loopback/link-local/CGNAT/ULA/multicast/unspecified/
 * broadcast address, and returns the vetted IP so callers pin the request via CURLOPT_RESOLVE.
 */
final class OutboundUrlGuard
{
    /**
     * @var list<string>
     */
    private const DISALLOWED_IPV4_CIDRS = [
        '0.0.0.0/8',       // "This host" / unspecified (RFC 1122)
        '10.0.0.0/8',      // Private (RFC 1918)
        '100.64.0.0/10',   // CGNAT / shared address space (RFC 6598)
        '127.0.0.0/8',     // Loopback (RFC 1122)
        '169.254.0.0/16',  // Link-local / cloud metadata (RFC 3927)
        '172.16.0.0/12',   // Private (RFC 1918)
        '192.0.0.0/24',    // IETF protocol assignments (RFC 6890)
        '192.0.2.0/24',    // TEST-NET-1 (RFC 5737)
        '192.88.99.0/24',  // 6to4 relay anycast deprecated (RFC 7526)
        '192.168.0.0/16',  // Private (RFC 1918)
        '198.18.0.0/15',   // Benchmarking (RFC 2544)
        '198.51.100.0/24', // TEST-NET-2 (RFC 5737)
        '203.0.113.0/24',  // TEST-NET-3 (RFC 5737)
        '224.0.0.0/4',     // Multicast (RFC 5771)
        '240.0.0.0/4',     // Reserved + broadcast 255.255.255.255 (RFC 1112 / 919)
    ];

    /**
     * @var list<string>
     */
    private const DISALLOWED_IPV6_CIDRS = [
        '::/128',        // Unspecified
        '::1/128',       // Loopback
        '::/96',         // Deprecated IPv4-compatible
        '::ffff:0:0/96', // IPv4-mapped IPv6
        '64:ff9b::/96',  // NAT64 well-known prefix (RFC 6052)
        '64:ff9b:1::/48', // NAT64 local-use (RFC 8215)
        '100::/64',      // Discard-only (RFC 6666)
        '2001::/32',     // Teredo (RFC 4380)
        '2001:2::/48',   // Benchmarking (RFC 5180)
        '2001:db8::/32', // Documentation (RFC 3849)
        '2002::/16',     // 6to4 (RFC 3056)
        'fc00::/7',      // Unique local (RFC 4193)
        'fe80::/10',     // Link-local (RFC 4291)
        'fec0::/10',     // Site-local deprecated
        'ff00::/8',      // Multicast (RFC 4291)
    ];

    public function __construct(
        private readonly DnsResolver $dnsResolver,
    ) {}

    public function validate(string $url): VettedOutboundUrl
    {
        $url = trim($url);
        if ($url === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $url) === 1 || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new DomainRuleViolation(
                errorCode: 'core.outbound_url_invalid',
                translationKey: 'core::errors.outbound_url_invalid',
            );
        }

        $parts = parse_url($url);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new DomainRuleViolation(
                errorCode: 'core.outbound_url_invalid',
                translationKey: 'core::errors.outbound_url_invalid',
            );
        }

        $allowInsecure = (bool) config('security.outbound.allow_insecure', false)
            && app()->environment(['local', 'testing']);

        $scheme = strtolower($parts['scheme']);
        if ($scheme !== 'https' && ! ($scheme === 'http' && $allowInsecure)) {
            throw new DomainRuleViolation(
                errorCode: 'core.outbound_url_scheme_denied',
                translationKey: 'core::errors.outbound_url_scheme_denied',
            );
        }

        $port = isset($parts['port']) ? (int) $parts['port'] : ($scheme === 'https' ? 443 : 80);
        $allowedPorts = $this->allowedPorts();
        if (! in_array($port, $allowedPorts, true)) {
            throw new DomainRuleViolation(
                errorCode: 'core.outbound_url_port_denied',
                translationKey: 'core::errors.outbound_url_port_denied',
                context: ['ports' => implode(', ', $allowedPorts)],
            );
        }

        $host = rtrim(strtolower(trim($parts['host'], '[]')), '.');
        if ($host === '' || preg_match('/^[a-z0-9._:-]+$/i', $host) !== 1) {
            throw new DomainRuleViolation(
                errorCode: 'core.outbound_url_invalid',
                translationKey: 'core::errors.outbound_url_invalid',
            );
        }

        if ($this->isIpLiteral($host)) {
            if ($allowInsecure && $host === '127.0.0.1') {
                return new VettedOutboundUrl(
                    url: $url,
                    scheme: $scheme,
                    host: $host,
                    port: $port,
                    resolvedIp: '127.0.0.1',
                );
            }

            throw new DomainRuleViolation(
                errorCode: 'core.outbound_url_ip_literal',
                translationKey: 'core::errors.outbound_url_ip_literal',
            );
        }

        if ($host === 'localhost' || str_ends_with($host, '.localhost')) {
            throw new DomainRuleViolation(
                errorCode: 'core.outbound_url_reserved_ip',
                translationKey: 'core::errors.outbound_url_reserved_ip',
            );
        }

        $ips = array_values(array_unique(array_filter(
            $this->dnsResolver->resolve($host),
            static fn (string $ip): bool => $ip !== '',
        )));

        if ($ips === []) {
            throw new DomainRuleViolation(
                errorCode: 'core.outbound_url_unresolved',
                translationKey: 'core::errors.outbound_url_unresolved',
            );
        }

        foreach ($ips as $ip) {
            if (self::isDisallowedIp($ip)) {
                throw new DomainRuleViolation(
                    errorCode: 'core.outbound_url_reserved_ip',
                    translationKey: 'core::errors.outbound_url_reserved_ip',
                );
            }
        }

        return new VettedOutboundUrl(
            url: $url,
            scheme: $scheme,
            host: $host,
            port: $port,
            resolvedIp: $ips[0],
        );
    }

    public static function isDisallowedIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return true;
        }

        $binary = inet_pton($ip);
        if ($binary === false) {
            return true;
        }

        $isIpv4 = strlen($binary) === 4;
        $cidrs = $isIpv4 ? self::DISALLOWED_IPV4_CIDRS : self::DISALLOWED_IPV6_CIDRS;

        foreach ($cidrs as $cidr) {
            if (self::ipInCidr($binary, $cidr)) {
                return true;
            }
        }

        $flag = $isIpv4 ? FILTER_FLAG_IPV4 : FILTER_FLAG_IPV6;

        return filter_var($ip, FILTER_VALIDATE_IP, $flag | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }

    private function isIpLiteral(string $host): bool
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return true;
        }

        // Catch alternate IPv4 notations (decimal, octal, hex, short form like 127.1).
        return preg_match('/^(0x[0-9a-f]+|\d+)(\.(0x[0-9a-f]+|\d+)){0,3}$/i', $host) === 1;
    }

    /**
     * @return list<int>
     */
    private function allowedPorts(): array
    {
        $configured = config('security.outbound.allowed_ports', [443]);
        if (! is_array($configured)) {
            return [443];
        }

        $ports = [];
        foreach ($configured as $port) {
            if (is_numeric($port) && (int) $port > 0 && (int) $port <= 65535) {
                $ports[] = (int) $port;
            }
        }

        return $ports !== [] ? array_values(array_unique($ports)) : [443];
    }

    private static function ipInCidr(string $binaryIp, string $cidr): bool
    {
        [$subnet, $prefixLength] = explode('/', $cidr, 2);
        $binarySubnet = inet_pton($subnet);
        if ($binarySubnet === false || strlen($binarySubnet) !== strlen($binaryIp)) {
            return false;
        }

        $prefix = (int) $prefixLength;
        $fullBytes = intdiv($prefix, 8);
        $remainingBits = $prefix % 8;

        if ($fullBytes > 0 && substr($binaryIp, 0, $fullBytes) !== substr($binarySubnet, 0, $fullBytes)) {
            return false;
        }

        if ($remainingBits === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $remainingBits)) & 0xFF;

        return (ord($binaryIp[$fullBytes]) & $mask) === (ord($binarySubnet[$fullBytes]) & $mask);
    }
}
