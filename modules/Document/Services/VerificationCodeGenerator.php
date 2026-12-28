<?php

declare(strict_types=1);

namespace Modules\Document\Services;

use Modules\Core\Tenancy\Tenancy;
use Modules\Document\Models\IssuedDocument;
use RuntimeException;

final class VerificationCodeGenerator
{
    public function generateUnique(int $maxAttempts = 10): string
    {
        $alphabet = (string) config('document.verification_code_alphabet', '23456789ABCDEFGHJKMNPQRSTUVWXYZ');
        $length = max(12, (int) config('document.verification_code_length', 12));
        $maxIndex = strlen($alphabet) - 1;

        if ($maxIndex < 15) {
            throw new RuntimeException('Verification code alphabet must contain at least 16 unambiguous characters.');
        }

        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            $code = '';
            for ($i = 0; $i < $length; $i++) {
                $code .= $alphabet[random_int(0, $maxIndex)];
            }

            $exists = Tenancy::bypass(
                static fn (): bool => IssuedDocument::query()
                    ->where('verification_code', $code)
                    ->exists(),
                'Check global uniqueness of issued document verification code',
            );

            if (! $exists) {
                return $code;
            }
        }

        throw new RuntimeException('Failed to generate a globally unique verification code.');
    }
}
