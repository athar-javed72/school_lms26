<?php

declare(strict_types=1);

namespace Modules\Identity\Support;

use InvalidArgumentException;
use Modules\Core\Enums\Portal;

final class PermissionRegistry
{
    /**
     * @var list<string>
     */
    public const ALLOWED_ACTIONS = [
        'view',
        'create',
        'update',
        'delete',
        'approve',
        'reject',
        'export',
        'import',
        'print',
        'assign',
        'publish',
        'manage',
        'restore',
        'generate',
        'mark',
        'submit',
        'finalize',
        'lock',
        'unlock',
        'convert',
        'issue',
        'verify',
        'reverse',
        'process',
        'override_window',
        'update_protected',
        'view_full',
        'impersonate',
    ];

    /**
     * @var array<string, array{
     *     key: string,
     *     module: string,
     *     resource: string,
     *     action: string,
     *     label_en: string,
     *     label_ur: string,
     *     is_sensitive: bool,
     *     allowed_scope_types: list<string>,
     *     portal: string,
     *     release: string,
     *     org_scope_only: bool,
     *     default_template_roles: array<string, string|null>
     * }>
     */
    private array $entries = [];

    /**
     * @param  array{
     *     key: string,
     *     module: string,
     *     resource: string,
     *     action: string,
     *     label_en: string,
     *     label_ur: string,
     *     is_sensitive: bool,
     *     allowed_scope_types: list<string>,
     *     portal: string,
     *     release: string,
     *     org_scope_only: bool,
     *     default_template_roles: array<string, string|null>
     * }  $entry
     */
    public function register(array $entry): void
    {
        $this->validateEntry($entry);
        $this->entries[$entry['key']] = $entry;
    }

    /**
     * @return list<array{
     *     key: string,
     *     module: string,
     *     resource: string,
     *     action: string,
     *     label_en: string,
     *     label_ur: string,
     *     is_sensitive: bool,
     *     allowed_scope_types: list<string>,
     *     portal: string,
     *     release: string,
     *     org_scope_only: bool,
     *     default_template_roles: array<string, string|null>
     * }>
     */
    public function all(): array
    {
        return array_values($this->entries);
    }

    /**
     * @return ?array{
     *     key: string,
     *     module: string,
     *     resource: string,
     *     action: string,
     *     label_en: string,
     *     label_ur: string,
     *     is_sensitive: bool,
     *     allowed_scope_types: list<string>,
     *     portal: string,
     *     release: string,
     *     org_scope_only: bool,
     *     default_template_roles: array<string, string|null>
     * }
     */
    public function get(string $key): ?array
    {
        return $this->entries[$key] ?? null;
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_keys($this->entries);
    }

    /**
     * @param  array{
     *     key: string,
     *     module: string,
     *     resource: string,
     *     action: string,
     *     label_en: string,
     *     label_ur: string,
     *     is_sensitive: bool,
     *     allowed_scope_types: list<string>,
     *     portal: string,
     *     release: string,
     *     org_scope_only: bool,
     *     default_template_roles: array<string, string|null>
     * }  $entry
     */
    private function validateEntry(array $entry): void
    {
        $required = [
            'key',
            'module',
            'resource',
            'action',
            'label_en',
            'label_ur',
            'is_sensitive',
            'allowed_scope_types',
            'portal',
            'release',
            'org_scope_only',
            'default_template_roles',
        ];

        foreach ($required as $field) {
            if (! array_key_exists($field, $entry)) {
                throw new InvalidArgumentException("Permission entry [{$entry['key']}] is missing required field [{$field}].");
            }
        }

        if (preg_match('/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/', $entry['key']) !== 1) {
            throw new InvalidArgumentException(
                "Permission key [{$entry['key']}] must match {module}.{resource}.{action}."
            );
        }

        $parts = explode('.', $entry['key']);
        if ($parts[0] !== $entry['module'] || $parts[1] !== $entry['resource'] || $parts[2] !== $entry['action']) {
            throw new InvalidArgumentException(
                "Permission key [{$entry['key']}] must align with module, resource and action fields."
            );
        }

        if (! in_array($entry['action'], self::ALLOWED_ACTIONS, true)) {
            throw new InvalidArgumentException(
                "Permission action [{$entry['action']}] on [{$entry['key']}] is not in the DEC-53 vocabulary."
            );
        }

        try {
            Portal::from($entry['portal']);
        } catch (\ValueError) {
            throw new InvalidArgumentException(
                "Permission [{$entry['key']}] has invalid portal [{$entry['portal']}]."
            );
        }

    }
}
