<?php

declare(strict_types=1);

namespace Modules\Core\Contracts\Attention;

interface AttentionItemProvider
{
    /**
     * @return list<AttentionItem>
     */
    public function items(): array;
}
