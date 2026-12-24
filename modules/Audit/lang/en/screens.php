<?php

declare(strict_types=1);

return [
    'logs' => [
        'title' => 'Audit log',
        'user' => 'User',
        'module' => 'Module',
        'action' => 'Action',
        'record' => 'Record',
        'from' => 'From date',
        'to' => 'To date',
        'ip' => 'IP address',
        'filter' => 'Filter',
        'empty' => 'No audit entries match these filters.',
        'when' => 'When',
        'reason' => 'Reason',
        'before' => 'Before',
        'after' => 'After',
        'correlation' => 'Correlation id',
        'agent' => 'User agent',
        'history' => 'History',
    ],
    'login' => [
        'title' => 'Login history',
        'event' => 'Event',
        'identifier' => 'Identifier',
        'when' => 'When',
        'ip' => 'IP address',
        'empty' => 'No login events yet.',
    ],
    'history' => [
        'title' => 'Record history',
        'empty' => 'This record has no history yet.',
        'open' => 'History',
    ],
    'platform' => [
        'title' => 'Platform audit',
        'empty' => 'No platform audit entries yet.',
    ],
    'export' => [
        'label' => 'Audit log',
        'title' => 'Export audit log',
        'description' => 'Your current filters will be applied to a queued, masked export file that expires after 24 hours.',
        'masking_notice' => 'Sensitive values (CNIC, B-Form, bank accounts, salaries, health, counseling, custody, secrets) remain masked in exported files.',
        'format' => 'File format',
        'submit' => 'Queue export',
        'queued' => 'Audit log export queued. Open My exports to download it once ready.',
        'cancel' => 'Cancel',
    ],
];
