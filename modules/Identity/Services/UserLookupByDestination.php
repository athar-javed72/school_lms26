<?php

declare(strict_types=1);

namespace Modules\Identity\Services;

use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Models\User;

final class UserLookupByDestination
{
    public function __construct(
        private readonly LoginIdentifierNormalizer $normalizer,
    ) {}

    public function find(string $destination, bool $platformHost): ?User
    {
        $normalized = $this->normalizer->normalize($destination);

        if ($normalized['value'] === '') {
            return null;
        }

        $column = match ($normalized['type']) {
            'mobile' => 'mobile_e164',
            'email' => 'email',
            'username' => 'username',
        };

        $query = User::query()->withoutGlobalScopes();

        if ($platformHost) {
            $query->whereNull('organization_id');
        } else {
            $organizationId = Tenancy::current()->organizationId;
            if ($organizationId === null) {
                return null;
            }

            $query->where('organization_key', (int) $organizationId);
        }

        return $query->where($column, $normalized['value'])->first();
    }
}
