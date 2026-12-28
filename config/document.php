<?php

declare(strict_types=1);

return [
    // Batch rendering chunk size (P02.4 Task 4: chunks of 50 subjects).
    'batch_chunk_size' => (int) env('DOCUMENT_BATCH_CHUNK_SIZE', 50),

    // Concurrent requests when rendering a chunk through Gotenberg.
    'batch_concurrency' => (int) env('DOCUMENT_BATCH_CONCURRENCY', 4),

    // Unambiguous Crockford-like alphabet (excludes 0, O, 1, I, L) for 12-char verification codes.
    'verification_code_alphabet' => '23456789ABCDEFGHJKMNPQRSTUVWXYZ',
    'verification_code_length' => 12,

    // PNG signature upload limits (private disk, re-encoded via ImageProcessor).
    'signature_max_bytes' => (int) env('DOCUMENT_SIGNATURE_MAX_BYTES', 2 * 1024 * 1024),
    'signature_max_width' => 1000,
    'signature_max_height' => 400,

    // Signed URL TTL (minutes) for document PDF and signature downloads.
    'signed_url_ttl_minutes' => (int) env('DOCUMENT_SIGNED_URL_TTL_MINUTES', 5),

    // Default pre-rendered PDF retention policy (DEC-215).
    'prerender_retention_months' => [
        'default' => 13,
        'fee_voucher' => 13,
        'report_card' => 24,
    ],

    // Default public verification URL path prefix (R2 SCR-DOC-006 target encoded into QR).
    'verify_path_prefix' => '/verify',
];
