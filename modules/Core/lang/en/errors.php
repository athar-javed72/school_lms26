<?php

declare(strict_types=1);

return [
    'validation_failed' => 'The given data was invalid.',
    'not_found' => 'The requested resource could not be found.',
    'forbidden' => 'You do not have permission to perform this action.',
    'unauthenticated' => 'Authentication is required to access this resource.',
    'edit_conflict' => 'This record was modified by someone else. Please reload and try again.',
    'precondition_required' => 'An If-Match header is required to update this resource.',
    'period_locked' => 'The period (:period) is locked for changes.',
    'idempotency_key_mismatch' => 'The idempotency key was reused with a different request payload.',
    'rate_limited' => 'Too many requests. Please wait before trying again.',
    'csrf_mismatch' => 'Your session has expired. Please refresh the page and try again.',
    'server_error' => 'An unexpected server error occurred. Please share the correlation ID with support.',
    'select_branch_first' => 'Please select a branch before performing this action.',
    'branch_not_allowed' => 'You do not have access to the selected branch.',
    'branch_immutable' => 'The branch of an existing record cannot be changed.',
    'organization_immutable' => 'The organization of an existing record cannot be changed.',
    'tenant_suspended' => 'This organization is currently suspended and in read-only mode.',
    'transaction_required' => 'This operation must execute inside an active database transaction.',
    'numbering_sequence_not_registered' => 'The numbering sequence (:key) is not registered.',
    'numbering_sequence_not_gapless' => 'The numbering sequence (:key) is not configured as gapless.',
    'numbering_lock_timeout' => 'Could not acquire the numbering lock in time. Please try again.',
    'svg_not_allowed' => 'SVG uploads are not permitted for security reasons.',
    'invalid_file_type' => 'The uploaded file type does not match the allowed formats for this purpose.',
    'file_too_large' => 'The uploaded file exceeds the maximum allowed size.',
    'infected_file' => 'The uploaded file failed the security scan and was rejected.',
    'invalid_phone_number' => 'The provided phone number is not valid.',
    'period_unlock_invalid_due_at' => 'Period unlock expiry must be in the future.',
    'idempotency_key_required' => 'An idempotency key is required for this request.',
    'separation_of_duties' => 'Separation of duties (:rule): :explanation',
];
