<?php

declare(strict_types=1);

return [
    'gotenberg_url' => env('GOTENBERG_URL', 'http://gotenberg:3000'),

    'connect_timeout' => (int) env('PDF_CONNECT_TIMEOUT', 5),
    'request_timeout' => (int) env('PDF_REQUEST_TIMEOUT', 30),
    'merge_timeout' => (int) env('PDF_MERGE_TIMEOUT', 120),

    'default_margin_mm' => 12.0,

    /*
     * Paper presets in inches (Gotenberg Chromium paperWidth / paperHeight).
     * D08 8.7 & D09 9.19: A4, A4 landscape 3-copy, Legal, A5, CR80 sheet.
     */
    'presets' => [
        'a4' => [
            'width' => 8.27,
            'height' => 11.69,
            'landscape' => false,
            'margin_mm' => 12.0,
        ],
        'a4_landscape' => [
            'width' => 8.27,
            'height' => 11.69,
            'landscape' => true,
            'margin_mm' => 12.0,
        ],
        'legal' => [
            'width' => 8.5,
            'height' => 14.0,
            'landscape' => false,
            'margin_mm' => 12.0,
        ],
        'a5' => [
            'width' => 5.83,
            'height' => 8.27,
            'landscape' => false,
            'margin_mm' => 10.0,
        ],
        'cr80_sheet' => [
            'width' => 8.27,
            'height' => 11.69,
            'landscape' => false,
            'margin_mm' => 6.0,
        ],
    ],
];
