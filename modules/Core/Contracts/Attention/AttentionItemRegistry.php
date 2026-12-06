<?php

declare(strict_types=1);

namespace Modules\Core\Contracts\Attention;

interface AttentionItemRegistry
{
    public function register(AttentionItemProvider $provider): void;

    /**
     * @return list<AttentionItem>
     */
    public function items(): array;
}
