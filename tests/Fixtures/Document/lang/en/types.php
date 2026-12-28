<?php

declare(strict_types=1);

return [
    'test_certificate' => [
        'label' => 'Test certificate',
        'description' => 'Test-only serialized certificate used to verify the document engine.',
        'fields' => [
            'achievement' => 'Achievement text',
            'remarks' => 'Remarks',
            'class_name' => 'Class name',
        ],
    ],
    'test_printable_slip' => [
        'label' => 'Test printable slip',
        'description' => 'Test-only printable (non-issuable) document.',
    ],
];
