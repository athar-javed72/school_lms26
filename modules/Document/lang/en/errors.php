<?php

declare(strict_types=1);

return [
    'remote_asset_forbidden' => 'PDF HTML must not reference remote URLs (:reference). All assets must be inlined.',
    'unknown_type' => 'Document type (:type) is not registered.',
    'type_not_issuable' => 'Document type (:type) is printable only and cannot be issued with a serial number.',
    'type_is_issuable' => 'Document type (:type) must be issued with a serial number. Use IssueDocument instead.',
    'missing_sequence_key' => 'Document type (:type) has no serial numbering sequence configured.',
    'snapshot_immutable' => 'Issued document content is immutable and cannot be modified.',
    'issued_delete_forbidden' => 'Issued documents cannot be deleted. Reissue or revoke the document instead.',
    'reason_too_short' => 'Please enter a reason of at least :min characters.',
    'not_reissuable' => 'Only an active issued document can be reissued (current status: :status).',
    'not_revocable' => 'Only an active issued document can be revoked (current status: :status).',
    'unsupported_locale_mode' => 'Locale mode (:mode) is not supported by this document type.',
    'signature_must_be_png' => 'Signature images must be PNG files.',
    'template_in_use' => 'This template cannot be deleted because issued documents reference it.',
];
