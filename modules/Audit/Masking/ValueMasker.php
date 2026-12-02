<?php

declare(strict_types=1);

namespace Modules\Audit\Masking;

final class ValueMasker
{
    public const MASK = '***';

    /**
     * Exact normalized field keys that hold Restricted data (D05 5.10, D12 12.3).
     *
     * @var list<string>
     */
    private const EXACT_MASKED_KEYS = [
        'cnic',
        'cnic_number',
        'cnic_no',
        'guardian_cnic',
        'father_cnic',
        'mother_cnic',
        'b_form',
        'bform',
        'b_form_number',
        'b_form_no',
        'iban',
        'bank_account',
        'bank_account_no',
        'bank_account_number',
        'bank_account_title',
        'account_number',
        'account_no',
        'routing_number',
        'sort_code',
        'swift_code',
        'salary',
        'basic_salary',
        'gross_salary',
        'net_salary',
        'allowance',
        'allowances',
        'deduction',
        'deductions',
        'bonus',
        'pay_rate',
        'hourly_rate',
        'stipend',
        'health',
        'health_notes',
        'health_profile',
        'health_details',
        'medical_notes',
        'medical_history',
        'diagnosis',
        'medication',
        'allergies',
        'counseling',
        'counselling',
        'counseling_notes',
        'counselling_notes',
        'counseling_text',
        'counselling_text',
        'session_notes',
        'custody',
        'custody_details',
        'custody_notes',
        'custody_restriction',
        'custody_restrictions',
        'custody_restriction_details',
        'password',
        'passwd',
        'otp',
        'code_hash',
        'token',
        'token_hash',
        'secret',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'recovery_codes',
        'remember_token',
        'api_key',
        'credentials',
        'private_key',
        'webhook_secret',
        'card_number',
        'cvv',
        'cvc',
    ];

    /**
     * @param  array<string, mixed>|null  $values
     * @param  list<string>  $extraMaskedFields
     * @return array<string, mixed>|null
     */
    public function mask(?array $values, array $extraMaskedFields = []): ?array
    {
        if ($values === null) {
            return null;
        }

        $normalizedExtra = array_map(
            static fn (string $field): string => self::normalizeKey($field),
            $extraMaskedFields,
        );

        /** @var array<string, mixed> $masked */
        $masked = $this->maskRecursive($values, $normalizedExtra);

        return $masked;
    }

    public function maskIdentifier(?string $identifier): string
    {
        if ($identifier === null) {
            return 'unknown';
        }

        $trimmed = trim($identifier);
        if ($trimmed === '') {
            return 'unknown';
        }

        if (str_contains($trimmed, self::MASK)) {
            return mb_substr($trimmed, 0, 100);
        }

        if (str_contains($trimmed, '@')) {
            $atPos = strrpos($trimmed, '@');
            if ($atPos === false) {
                return self::MASK;
            }

            $local = substr($trimmed, 0, $atPos);
            $domain = substr($trimmed, $atPos + 1);
            $firstChar = $local !== '' ? mb_substr($local, 0, 1) : '';

            return mb_substr("{$firstChar}".self::MASK."@{$domain}", 0, 100);
        }

        if (preg_match('/^\+?[\d\s\-().]{7,25}$/', $trimmed) === 1) {
            $digits = preg_replace('/\D/', '', $trimmed) ?? '';
            $length = strlen($digits);

            if ($length <= 3) {
                return self::MASK;
            }

            $last3 = substr($digits, -3);

            return mb_substr(str_repeat('*', max(3, $length - 3)).$last3, 0, 100);
        }

        $firstChar = mb_substr($trimmed, 0, 1);

        return mb_substr($firstChar.self::MASK, 0, 100);
    }

    /**
     * @param  array<mixed>  $data
     * @param  list<string>  $normalizedExtra
     * @return array<mixed>
     */
    private function maskRecursive(array $data, array $normalizedExtra): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            if (is_string($key) && $this->shouldMaskKey($key, $normalizedExtra)) {
                $result[$key] = $value === null ? null : self::MASK;

                continue;
            }

            if (is_array($value)) {
                $result[$key] = $this->maskRecursive($value, $normalizedExtra);

                continue;
            }

            $result[$key] = $value;
        }

        return $result;
    }

    /**
     * @param  list<string>  $normalizedExtra
     */
    private function shouldMaskKey(string $key, array $normalizedExtra): bool
    {
        $normalized = self::normalizeKey($key);
        if ($normalized === '') {
            return false;
        }

        if (in_array($normalized, $normalizedExtra, true)) {
            return true;
        }

        if (str_ends_with($normalized, '_encrypted') || str_ends_with($normalized, '_lookup_hash')) {
            return true;
        }

        if (in_array($normalized, self::EXACT_MASKED_KEYS, true)) {
            return true;
        }

        if (! str_ends_with($normalized, '_last4')
            && preg_match('/(?:^|_)(?:cnic|b_form|bform)(?:$|_)/', $normalized) === 1) {
            return true;
        }

        if (preg_match('/(?:^|_)(?:iban|bank_account|account_no|account_number|routing_number|sort_code|swift_code)(?:$|_)/', $normalized) === 1) {
            return true;
        }

        if (preg_match('/(?:^|_)(?:salary|allowance|allowances|deduction|deductions|basic_pay|gross_pay|net_pay|pay_rate|hourly_rate)(?:$|_)/', $normalized) === 1) {
            return true;
        }

        if (! preg_match('/^(?:is|has)_/', $normalized)
            && preg_match('/(?:^|_)(?:health|medical|diagnosis|medication|counseling|counselling|custody)(?:$|_)/', $normalized) === 1) {
            return true;
        }

        if (preg_match('/(?:^|_)(?:password|passwd|secret|token|otp|api_key|credentials|private_key)(?:$|_)/', $normalized) === 1) {
            return true;
        }

        return false;
    }

    private static function normalizeKey(string $key): string
    {
        return strtolower(str_replace(['-', ' '], '_', trim($key)));
    }
}
