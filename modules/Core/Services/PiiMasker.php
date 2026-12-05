<?php

declare(strict_types=1);

namespace Modules\Core\Services;

final class PiiMasker
{
    public function __construct(
        private readonly ImpersonationGuard $impersonation,
    ) {}

    /**
     * Reveal a restricted value only when the caller is allowed and the session is not impersonating.
     */
    public function display(?string $value, string $type, bool $allowed): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        if ($allowed && ! $this->impersonation->masksRestricted()) {
            return $value;
        }

        return match ($type) {
            'cnic' => $this->maskCnic($value),
            'phone' => $this->maskPhone($value),
            'account' => $this->maskGeneric($value, 0, 4),
            default => $this->maskGeneric($value, 0, 0),
        };
    }

    public function maskCnic(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        $digits = preg_replace('/\D+/', '', $value) ?? '';

        if (strlen($digits) < 5) {
            return str_repeat('•', max(strlen($value), 4));
        }

        $prefix = substr($digits, 0, 5);
        $suffix = substr($digits, -1);

        return $prefix.'-•••••••-'.$suffix;
    }

    public function maskPhone(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        $digits = preg_replace('/\D+/', '', $value) ?? '';

        if (strlen($digits) < 6) {
            return str_repeat('•', max(strlen($value), 4));
        }

        $prefix = substr($digits, 0, 4);
        $suffix = substr($digits, -2);

        return $prefix.' •••••'.$suffix;
    }

    public function maskGeneric(?string $value, int $keepStart = 0, int $keepEnd = 0): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        $length = mb_strlen($value);

        if ($keepStart + $keepEnd >= $length) {
            return str_repeat('•', $length);
        }

        $start = $keepStart > 0 ? mb_substr($value, 0, $keepStart) : '';
        $end = $keepEnd > 0 ? mb_substr($value, -$keepEnd) : '';
        $maskedLength = max(4, $length - $keepStart - $keepEnd);

        return $start.str_repeat('•', $maskedLength).$end;
    }
}
