<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use Modules\Core\Enums\Portal;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Identity\Definitions\RoleTemplates;
use Modules\Identity\Support\PermissionRegistry;

/**
 * Builds the expected role × permission matrix from the same definitions used by identity:sync-permissions.
 *
 * @phpstan-type Matrix array<string, array<string, string|null|false>>
 */
final class RbacMatrixBuilder
{
    /**
     * @return Matrix
     */
    public static function build(): array
    {
        /** @var PermissionRegistry $registry */
        $registry = app(PermissionRegistry::class);

        /** @var Matrix $matrix */
        $matrix = [];

        foreach (RoleTemplates::tenant() as $template) {
            $slug = $template['slug'];
            if (in_array($slug, ['student', 'guardian'], true)) {
                continue;
            }
            $matrix[$slug] = [];
        }

        foreach (RoleTemplates::platform() as $template) {
            $matrix[$template['slug']] = [];
        }

        foreach ($registry->all() as $entry) {
            $portal = Portal::from($entry['portal']);
            $key = $entry['key'];

            if ($portal === Portal::App) {
                foreach ($entry['default_template_roles'] as $roleSlug => $visibilityOverride) {
                    if ($roleSlug === 'org_owner' || in_array($roleSlug, ['student', 'guardian'], true)) {
                        continue;
                    }

                    if (! array_key_exists($roleSlug, $matrix)) {
                        continue;
                    }

                    $matrix[$roleSlug][$key] = self::normalizeVisibility($visibilityOverride);
                }

                if (array_key_exists('org_owner', $matrix)) {
                    $matrix['org_owner'][$key] = VisibilityLevel::Organization->value;
                }

                continue;
            }

            if ($portal === Portal::Platform) {
                foreach ($entry['default_template_roles'] as $roleSlug => $visibilityOverride) {
                    if (! array_key_exists($roleSlug, $matrix)) {
                        continue;
                    }

                    $matrix[$roleSlug][$key] = self::normalizeVisibility($visibilityOverride);
                }

                if (array_key_exists('platform_super_admin', $matrix)) {
                    $matrix['platform_super_admin'][$key] = VisibilityLevel::Organization->value;
                }
            }
        }

        return $matrix;
    }

    /**
     * @param  Matrix  $matrix
     */
    public static function countExpectations(array $matrix): int
    {
        $count = 0;

        foreach ($matrix as $grants) {
            foreach ($grants as $visibility) {
                if ($visibility !== false) {
                    $count++;
                }
            }
        }

        return $count;
    }

    private static function normalizeVisibility(mixed $visibilityOverride): ?string
    {
        if (! is_string($visibilityOverride) || $visibilityOverride === '') {
            return null;
        }

        return VisibilityLevel::from($visibilityOverride)->value;
    }
}
