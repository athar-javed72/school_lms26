<?php

declare(strict_types=1);

namespace Modules\Document\Definitions;

use Modules\Document\Contracts\DocumentType;

final class DocumentTypes
{
    /**
     * Production document types contributed by the Document module itself.
     * Real types (fee_voucher, fee_receipt, report_card, admit_card, certificates, id_card)
     * are contributed by their owning modules in PH-06 to PH-09.
     *
     * @return list<class-string<DocumentType>>
     */
    public static function definitions(): array
    {
        return [];
    }
}
