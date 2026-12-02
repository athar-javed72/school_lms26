<?php

declare(strict_types=1);

namespace Modules\Platform\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Modules\Core\Contracts\Tenancy\TenantResolver;
use Modules\Organization\Models\Organization;
use Modules\Platform\Database\Factories\OrganizationDomainFactory;
use Modules\Platform\Enums\DomainType;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $domain
 * @property DomainType $type
 * @property bool $is_primary
 * @property string|null $verification_token
 * @property CarbonImmutable|null $verified_at
 * @property string|null $tls_status
 * @property CarbonImmutable|null $redirect_until
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class OrganizationDomain extends Model
{
    /** @use HasFactory<OrganizationDomainFactory> */
    use HasFactory;

    protected $table = 'organization_domains';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'organization_id',
        'domain',
        'type',
        'is_primary',
        'verification_token',
        'verified_at',
        'tls_status',
        'redirect_until',
    ];

    protected static function booted(): void
    {
        self::saving(static function (self $domain): void {
            $domain->domain = Str::lower(trim((string) $domain->domain));
        });

        $invalidate = static function (self $domain): void {
            if (! app()->bound(TenantResolver::class)) {
                return;
            }

            /** @var TenantResolver $resolver */
            $resolver = app(TenantResolver::class);
            $resolver->invalidateHost((string) $domain->domain);

            $originalDomain = $domain->getOriginal('domain');
            if (is_string($originalDomain) && $originalDomain !== '' && $originalDomain !== $domain->domain) {
                $resolver->invalidateHost($originalDomain);
            }

            $resolver->invalidateForOrganization((int) $domain->organization_id);

            $originalOrgId = $domain->getOriginal('organization_id');
            if ((is_int($originalOrgId) || is_string($originalOrgId)) && (int) $originalOrgId !== (int) $domain->organization_id) {
                $resolver->invalidateForOrganization((int) $originalOrgId);
            }
        };

        self::saved($invalidate);
        self::deleted($invalidate);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'organization_id' => 'integer',
            'type' => DomainType::class,
            'is_primary' => 'boolean',
            'verified_at' => 'immutable_datetime',
            'redirect_until' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }
}
