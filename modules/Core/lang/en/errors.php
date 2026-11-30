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
];
