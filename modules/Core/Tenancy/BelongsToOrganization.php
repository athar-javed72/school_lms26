<?php

declare(strict_types=1);

namespace Modules\Core\Tenancy;

use Illuminate\Database\Eloquent\Model;
use Modules\Core\Exceptions\DomainRuleViolation;

trait BelongsToOrganization
{
    public function initializeBelongsToOrganization(): void
    {
        $this->mergeGuarded(['organization_id']);

        if (in_array('organization_id', $this->fillable, true)) {
            $this->fillable = array_values(array_diff($this->fillable, ['organization_id']));
        }
    }

    public static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope(new OrganizationScope);

        static::creating(static function (Model $model): void {
            if (Tenancy::isBypassed()) {
                $existing = $model->getAttribute('organization_id');
                if ($existing === null) {
                    $model->setAttribute('organization_id', Tenancy::current()->requireOrganization());
                }

                return;
            }

            $organizationId = Tenancy::current()->requireOrganization();
            $model->setAttribute('organization_id', $organizationId);
        });

        static::updating(static function (Model $model): void {
            if ($model->isDirty('organization_id') && $model->getOriginal('organization_id') !== null) {
                throw new DomainRuleViolation(
                    errorCode: 'core.organization_immutable',
                    translationKey: 'core::errors.organization_immutable',
                );
            }
        });
    }
}
