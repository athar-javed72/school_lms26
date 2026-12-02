<?php

declare(strict_types=1);

namespace Modules\Identity\Services;

use Modules\Core\Services\PhoneNumberNormalizer;

final class LoginIdentifierNormalizer
{
    public function __construct(
        private readonly PhoneNumberNormalizer $phoneNumberNormalizer,
    ) {}

    /**
     * @return array{type: 'mobile'|'email'|'username', value: string}
     */
    public function normalize(string $identifier): array
    {
        $trimmed = trim($identifier);

        if ($trimmed === '') {
            return ['type' => 'username', 'value' => ''];
        }

        if (str_contains($trimmed, '@')) {
            return [
                'type' => 'email',
                'value' => mb_strtolower($trimmed),
            ];
        }

        $digitsOnly = preg_replace('/[^\d+]/', '', $trimmed) ?? '';
        $looksLikePhone = preg_match('/^\+?\d{10,15}$/', $digitsOnly) === 1
            || preg_match('/^0\d{10}$/', preg_replace('/\D/', '', $trimmed) ?? '') === 1
            || preg_match('/^03\d{9}$/', preg_replace('/\D/', '', $trimmed) ?? '') === 1;

        if ($looksLikePhone && $this->phoneNumberNormalizer->isValid($trimmed)) {
            return [
                'type' => 'mobile',
                'value' => $this->phoneNumberNormalizer->toE164($trimmed),
            ];
        }

        return [
            'type' => 'username',
            'value' => mb_strtolower($trimmed),
        ];
    }
}
