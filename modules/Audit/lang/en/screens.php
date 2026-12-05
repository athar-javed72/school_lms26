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
];
