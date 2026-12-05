<?php

declare(strict_types=1);

namespace Modules\Platform\Services;

use Modules\Organization\Models\Organization;

final class SlugRules
{
    public function normalize(string $slug): string
    {
        return strtolower(trim($slug));
    }

    public function error(string $slug, ?int $ignoreOrganizationId = null): ?string
    {
        $slug = $this->normalize($slug);

        if (preg_match('/^[a-z0-9](?:[a-z0-9-]{1,38}[a-z0-9])$/', $slug) !== 1) {
            return 'platform.slug_invalid';
        }

        /** @var list<string> $reserved */
        $reserved = config('darsora.reserved_slugs', []);
        if (in_array($slug, $reserved, true)) {
            return 'platform.slug_reserved';
        }

        $query = Organization::query()->where('slug', $slug);
        if ($ignoreOrganizationId !== null) {
            $query->where('id', '!=', $ignoreOrganizationId);
        }

        if ($query->exists()) {
            return 'platform.slug_taken';
        }

        return null;
    }

    public function domainFor(string $slug): string
    {
        $root = strtolower(trim((string) config('darsora.root_domain', 'darsora.test')));

        return $this->normalize($slug).'.'.$root;
    }
}
