<?php

declare(strict_types=1);

return [
    'unknown_import_type' => 'The selected import type is not registered.',
    'unknown_export_type' => 'The selected export type is not registered.',
    'unsupported_export_format' => 'The selected export format is not supported for this export.',
    'macro_rejected' => 'Macro-enabled spreadsheets are not allowed for security reasons.',
    'external_links_rejected' => 'Spreadsheets containing external links or data connections are not allowed.',
    'invalid_spreadsheet' => 'The uploaded spreadsheet could not be safely read.',
    'spreadsheet_too_large' => 'The uncompressed spreadsheet content exceeds the allowed safety limit.',
    'file_missing' => 'The uploaded file could not be found.',
    'row_limit_exceeded' => 'The file exceeds the maximum allowed row count (:max_rows).',
    'invalid_state' => 'This import job cannot be updated in its current state.',
    'not_validated' => 'Validate the import file before committing rows.',
    'required_columns_unmapped' => 'Map all required columns before validating: :columns.',
    'required_field' => ':column is required.',
    'invalid_email' => ':column must be a valid email address.',
    'invalid_integer' => ':column must be a whole number.',
    'invalid_boolean' => ':column must be yes/no, true/false, or 1/0.',
    'invalid_enum' => ':column value is invalid: :value.',
    'invalid_date' => ':column must match date format :format.',
    'formula_rejected' => 'Formulas are not allowed in import files (:column).',
    'duplicate_in_file' => 'Duplicate :field inside file (matches row :row).',
    'chunk_failed' => 'This batch of rows could not be saved and was rolled back.',
    'export_expired' => 'This export link has expired or is no longer available.',
];
