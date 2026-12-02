<?php

declare(strict_types=1);

namespace Modules\Core\Logging;

use DateTimeInterface;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;
use Stringable;
use Throwable;
use UnitEnum;

final class SensitiveDataScrubber
{
    public const REDACTED = '[REDACTED]';

    private const MAX_DEPTH = 12;

    /**
     * Normalized keys (lowercase, underscores) whose values must always be removed.
     *
     * @var list<string>
     */
    private const EXACT_REDACTED_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'new_password',
        'passwd',
        'otp',
        'otp_code',
        'verification_code',
        'auth_code',
        'recovery_code',
        'recovery_codes',
        'reset_code',
        'code',
        'code_hash',
        'two_factor_code',
        'pin',
        'token',
        'token_hash',
        'access_token',
        'refresh_token',
        'bearer_token',
        'id_token',
        'csrf_token',
        'api_token',
        'remember_token',
        'reset_token',
        'device_token',
        'secret',
        'client_secret',
        'app_secret',
        'webhook_secret',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'api_key',
        'apikey',
        'x_api_key',
        'secret_key',
        'private_key',
        'encryption_key',
        'lookup_hash_pepper',
        'authorization',
        'proxy_authorization',
        'x_authorization',
        'cookie',
        'cookies',
        'set_cookie',
        'set_cookies',
        'cnic',
        'cnic_number',
        'cnic_encrypted',
        'guardian_cnic',
        'father_cnic',
        'mother_cnic',
        'b_form',
        'bform',
        'b_form_number',
        'b_form_no',
        'b_form_encrypted',
        'iban',
        'bank_account',
        'bank_account_number',
        'bank_account_no',
        'bank_account_title',
        'account_number',
        'account_no',
        'routing_number',
        'sort_code',
        'swift_code',
        'card_number',
        'card_no',
        'pan',
        'cvv',
        'cvc',
        'request_body',
        'raw_body',
        'http_request_body',
    ];

    /**
     * Substrings indicating a sensitive key.
     *
     * @var list<string>
     */
    private const KEY_SUBSTRINGS = [
        'password',
        'passwd',
        'secret',
        'token',
        'api_key',
        'apikey',
        'authorization',
        'cookie',
        'iban',
        'bank_account',
    ];

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    public static function scrubArray(array $data, int $depth = 0): array
    {
        if ($depth >= self::MAX_DEPTH) {
            return ['_truncated' => self::REDACTED];
        }

        $result = [];

        foreach ($data as $key => $value) {
            if (is_string($key) && self::isSensitiveKey($key)) {
                $result[$key] = self::REDACTED;

                continue;
            }

            $result[$key] = self::scrubValue($value, $depth + 1);
        }

        return $result;
    }

    public static function scrubValue(mixed $value, int $depth = 0): mixed
    {
        if ($depth >= self::MAX_DEPTH) {
            return self::REDACTED;
        }

        if (is_string($value)) {
            return self::scrubString($value);
        }

        if (is_array($value)) {
            return self::scrubArray($value, $depth);
        }

        if ($value === null || is_scalar($value) || $value instanceof UnitEnum || $value instanceof DateTimeInterface || $value instanceof Throwable) {
            return $value;
        }

        if ($value instanceof Arrayable) {
            return self::scrubArray($value->toArray(), $depth);
        }

        if ($value instanceof JsonSerializable) {
            $serialized = $value->jsonSerialize();

            return is_array($serialized)
                ? self::scrubArray($serialized, $depth)
                : self::scrubValue($serialized, $depth + 1);
        }

        if ($value instanceof Stringable) {
            return self::scrubString((string) $value);
        }

        return $value;
    }

    public static function isSensitiveKey(string $key): bool
    {
        $normalized = strtolower(str_replace(['-', ' '], '_', trim($key)));
        if ($normalized === '') {
            return false;
        }

        if (in_array($normalized, self::EXACT_REDACTED_KEYS, true)) {
            return true;
        }

        foreach (self::KEY_SUBSTRINGS as $needle) {
            if (str_contains($normalized, $needle)) {
                return true;
            }
        }

        if (preg_match('/(?:^|_)account_(?:no|num|number)(?:$|_)/', $normalized) === 1) {
            return true;
        }

        if (preg_match('/(?:^|_)otp(?:$|_)/', $normalized) === 1) {
            return true;
        }

        if (! str_ends_with($normalized, '_last4')
            && preg_match('/(?:^|_)(?:cnic|b_form|bform)(?:$|_)/', $normalized) === 1) {
            return true;
        }

        return false;
    }

    public static function scrubString(string $text): string
    {
        if ($text === '') {
            return '';
        }

        // DSN / URI passwords (e.g., mysql://user:pass@host)
        $text = (string) preg_replace(
            '/\b([a-z][a-z0-9+.-]*:\/\/[^:\s\/@]+:)([^@\s\/]+)(@)/i',
            '$1'.self::REDACTED.'$3',
            $text,
        );

        // Bearer / Basic credentials
        $text = (string) preg_replace(
            '/\b(Bearer|Basic)\s+[A-Za-z0-9\-._~+\/]+=*/i',
            '$1 '.self::REDACTED,
            $text,
        );

        // Header-style Authorization / Cookie / Set-Cookie / X-Api-Key lines
        $text = (string) preg_replace(
            '/(?im)^((?:proxy-)?authorization|set-cookie|cookie|x-api-key)\s*:\s*.*$/',
            '$1: '.self::REDACTED,
            $text,
        );

        // Inline key=value or key: value pairs for sensitive keys
        $text = (string) preg_replace(
            '/(?i)(?<![A-Za-z0-9_])(["\']?(?:password|password_confirmation|current_password|new_password|otp|code|token|access_token|refresh_token|secret|client_secret|api_key|apikey|authorization|cookie|set-cookie|cnic|b_form|bform|iban|bank_account|account_number)["\']?\s*[:=]\s*)(?:"[^"]*"|\'[^\']*\'|[^\s,&;\r\n]+)/',
            '$1'.self::REDACTED,
            $text,
        );

        // Formatted Pakistani CNIC / B-Form (12345-1234567-1)
        $text = (string) preg_replace(
            '/\b\d{5}-\d{7}-\d\b/',
            self::REDACTED,
            $text,
        );

        // Unspaced IBANs verified via ISO 7064 MOD-97-10 (e.g., PK36SCBL0000001123456702)
        $text = (string) preg_replace_callback(
            '/\b[A-Z]{2}\d{2}[A-Z0-9]{11,30}\b/i',
            static function (array $matches): string {
                return self::isValidIban($matches[0]) ? self::REDACTED : $matches[0];
            },
            $text,
        );

        // Spaced/hyphenated print-format IBANs (peeling trailing non-IBAN tokens such as "NEXT")
        $text = (string) preg_replace_callback(
            '/\b[A-Z]{2}\d{2}(?:[ -][A-Z0-9]{2,4}){2,8}\b/i',
            static function (array $matches): string {
                return self::redactGroupedIbanMatch($matches[0]);
            },
            $text,
        );

        // Payment card numbers: 13-19 digit runs passing Luhn
        $text = (string) preg_replace_callback(
            '/(?<!\d)(?:\d[ -]?){12,18}\d(?!\d)/',
            static function (array $matches): string {
                $digits = preg_replace('/\D/', '', $matches[0]) ?? '';
                $length = strlen($digits);

                if ($length < 13 || $length > 19 || ! self::passesLuhn($digits)) {
                    return $matches[0];
                }

                return str_repeat('*', $length - 4).substr($digits, -4);
            },
            $text,
        );

        return $text;
    }

    public static function passesLuhn(string $digits): bool
    {
        if (preg_match('/^\d{13,19}$/', $digits) !== 1) {
            return false;
        }

        $sum = 0;
        $double = false;

        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            $digit = (int) $digits[$i];

            if ($double) {
                $digit *= 2;
                if ($digit > 9) {
                    $digit -= 9;
                }
            }

            $sum += $digit;
            $double = ! $double;
        }

        return $sum % 10 === 0;
    }

    public static function isValidIban(string $candidate): bool
    {
        $normalized = strtoupper((string) preg_replace('/[\s-]/', '', $candidate));
        $length = strlen($normalized);

        if ($length < 15 || $length > 34) {
            return false;
        }

        if (preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $normalized) !== 1) {
            return false;
        }

        // Require at least 6 digits in the BBAN portion to avoid false positives on identifiers.
        if (preg_match_all('/\d/', substr($normalized, 4)) < 6) {
            return false;
        }

        $rearranged = substr($normalized, 4).substr($normalized, 0, 4);
        $remainder = 0;

        for ($i = 0, $len = strlen($rearranged); $i < $len; $i++) {
            $char = $rearranged[$i];
            $numeric = ctype_alpha($char) ? (string) (ord($char) - 55) : $char;

            for ($j = 0, $nLen = strlen($numeric); $j < $nLen; $j++) {
                $remainder = (($remainder * 10) + (int) $numeric[$j]) % 97;
            }
        }

        return $remainder === 1;
    }

    private static function redactGroupedIbanMatch(string $match): string
    {
        if (self::isValidIban($match)) {
            return self::REDACTED;
        }

        $parts = preg_split('/([ -])/', $match, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (! is_array($parts) || count($parts) < 7) {
            return $match;
        }

        for ($end = count($parts) - 2; $end >= 7; $end -= 2) {
            $prefix = implode('', array_slice($parts, 0, $end));
            if (self::isValidIban($prefix)) {
                return self::REDACTED.implode('', array_slice($parts, $end));
            }
        }

        return $match;
    }
}
