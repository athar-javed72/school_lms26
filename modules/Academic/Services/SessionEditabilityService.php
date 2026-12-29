<?php

declare(strict_types=1);

namespace Modules\Academic\Services;

use Modules\Academic\Contracts\SessionStateGuard;
use Modules\Academic\Enums\SessionStatus;
use Modules\Academic\Models\AcademicSession;
use Modules\Core\Exceptions\DomainRuleViolation;

/**
 * Owner Decision D:
 * - Planning and active: fully editable.
 * - Closing: no create or reactivate; existing names, capacity, room, shift, periods, components editable.
 * - Closed: strictly read-only for everyone.
 */
final class SessionEditabilityService implements SessionStateGuard
{
    public function canCreateOrReactivate(AcademicSession $session): bool
    {
        return in_array($session->status, [SessionStatus::Planning, SessionStatus::Active], true);
    }

    public function canEdit(AcademicSession $session): bool
    {
        return $session->status !== SessionStatus::Closed;
    }

    public function assertCanCreateOrReactivate(AcademicSession $session): void
    {
        if ($session->status === SessionStatus::Closed) {
            throw new DomainRuleViolation(
                errorCode: 'academic.session_closed_readonly',
                translationKey: 'academic::errors.session_closed_readonly',
            );
        }

        if ($session->status === SessionStatus::Closing) {
            throw new DomainRuleViolation(
                errorCode: 'academic.session_closing_no_create',
                translationKey: 'academic::errors.session_closing_no_create',
            );
        }
    }

    public function assertCanEdit(AcademicSession $session): void
    {
        if ($session->status === SessionStatus::Closed) {
            throw new DomainRuleViolation(
                errorCode: 'academic.session_closed_readonly',
                translationKey: 'academic::errors.session_closed_readonly',
            );
        }
    }

    public function creationBlockedReason(AcademicSession $session): ?string
    {
        return match ($session->status) {
            SessionStatus::Closed => __('academic::errors.session_closed_readonly'),
            SessionStatus::Closing => __('academic::errors.session_closing_no_create'),
            default => null,
        };
    }

    public function editBlockedReason(AcademicSession $session): ?string
    {
        return $session->status === SessionStatus::Closed
            ? __('academic::errors.session_closed_readonly')
            : null;
    }
}
