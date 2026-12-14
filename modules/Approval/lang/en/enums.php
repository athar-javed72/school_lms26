<?php

declare(strict_types=1);

return [
    'request_status' => [
        'pending' => 'Pending',
        'returned' => 'Returned',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'withdrawn' => 'Withdrawn',
        'apply_failed' => 'Apply failed',
        'expired' => 'Expired',
    ],
    'step_status' => [
        'pending' => 'Pending',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'returned' => 'Returned',
        'skipped' => 'Skipped',
        'escalated' => 'Escalated',
    ],
    'assignee_status' => [
        'pending' => 'Pending',
        'acted' => 'Acted',
        'superseded' => 'Superseded',
    ],
    'action_type' => [
        'submitted' => 'Submitted',
        'resubmitted' => 'Resubmitted',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'returned' => 'Returned',
        'withdrawn' => 'Withdrawn',
        'escalated' => 'Escalated',
        'commented' => 'Commented',
        'applied' => 'Applied',
        'apply_failed' => 'Apply failed',
    ],
    'step_mode' => [
        'any' => 'Any one',
        'all' => 'All must approve',
    ],
];
