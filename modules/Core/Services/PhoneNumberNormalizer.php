<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumber;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;
use Modules\Core\Exceptions\DomainRuleViolation;

final class PhoneNumberNormalizer
{
    public function toE164(string $input, string $defaultRegion = 'PK'): string
    {
        $util = PhoneNumberUtil::getInstance();
        $parsed = $this->parseValid($util, $input, $defaultRegion);

        return $util->format($parsed, PhoneNumberFormat::E164);
    }

    public function formatDisplay(string $input, string $defaultRegion = 'PK'): string
    {
        $util = PhoneNumberUtil::getInstance();
        $parsed = $this->parseValid($util, $input, $defaultRegion);

        return $util->format($parsed, PhoneNumberFormat::NATIONAL);
    }

    public function isValid(string $input, string $defaultRegion = 'PK'): bool
    {
        $trimmed = trim($input);
        if ($trimmed === '') {
            return false;
        }

        $util = PhoneNumberUtil::getInstance();

        try {
            $parsed = $util->parse($trimmed, $defaultRegion);

            return $util->isValidNumber($parsed);
        } catch (NumberParseException) {
            return false;
        }
    }

    private function parseValid(
        PhoneNumberUtil $util,
        string $input,
        string $defaultRegion,
    ): PhoneNumber {
        $trimmed = trim($input);
        if ($trimmed === '') {
            throw new DomainRuleViolation(
                errorCode: 'core.invalid_phone_number',
                translationKey: 'core::errors.invalid_phone_number',
            );
        }

        try {
            $parsed = $util->parse($trimmed, $defaultRegion);
        } catch (NumberParseException $e) {
            throw new DomainRuleViolation(
                errorCode: 'core.invalid_phone_number',
                translationKey: 'core::errors.invalid_phone_number',
                previous: $e,
            );
        }

        if (! $util->isValidNumber($parsed)) {
            throw new DomainRuleViolation(
                errorCode: 'core.invalid_phone_number',
                translationKey: 'core::errors.invalid_phone_number',
            );
        }

        return $parsed;
    }
}
