<?php

declare(strict_types=1);

return [
    'last_org_owner' => 'At least one active organization owner must remain.',
    'locked_role' => 'This role is locked and cannot be changed.',
    'role_has_assignments' => 'This role still has active assignments and cannot be deleted.',
    'escalation_denied' => 'You cannot grant permissions or roles beyond your own effective access.',
    'overlapping_assignment' => 'This user already has an overlapping assignment for the same role and scope.',
    'principal_role_not_allowed' => 'Principals cannot assign the role :role_slug.',
    'invalid_scope' => 'The assignment scope is outside your allowed scope.',
    'reason_required' => 'A reason of at least 10 characters is required.',
    'user_inactive' => 'The user is already inactive.',
    'protected_user_reason' => 'A reason is required when changing protected user fields.',
    'otp_invalid' => 'The code is invalid or has expired.',
    'otp_send_limit' => 'Too many codes were sent. Try again later.',
    'otp_log_delivery_forbidden' => 'Log OTP delivery is not allowed in production.',
    'trusted_device_destination_missing' => 'A mobile number or email is required to trust this device.',
    'platform_role_invalid' => 'Choose one of the three platform roles.',
];
