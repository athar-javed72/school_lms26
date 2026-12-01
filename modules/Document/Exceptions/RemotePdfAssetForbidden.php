<?php

declare(strict_types=1);

namespace Modules\Document\Exceptions;

use Modules\Core\Exceptions\DomainRuleViolation;

final class RemotePdfAssetForbidden extends DomainRuleViolation
{
    public function __construct(string $reference)
    {
        parent::__construct(
            errorCode: 'document.remote_asset_forbidden',
            translationKey: 'document::errors.remote_asset_forbidden',
            context: ['reference' => $reference],
        );
    }
}
