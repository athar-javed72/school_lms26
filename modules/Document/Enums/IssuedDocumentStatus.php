<?php

declare(strict_types=1);

namespace Modules\Document\Enums;

enum IssuedDocumentStatus: string
{
    case Issued = 'issued';
    case Superseded = 'superseded';
    case Revoked = 'revoked';

    public function label(): string
    {
        return __("document::enums.issued_status.{$this->value}");
    }

    public function isVerifiable(): bool
    {
        return $this === self::Issued;
    }
}
