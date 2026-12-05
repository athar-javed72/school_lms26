<?php

declare(strict_types=1);

namespace Modules\Reporting\Support;

use Modules\Core\Contracts\Attention\AttentionItemProvider;
use Modules\Core\Contracts\Attention\AttentionItemRegistry as AttentionItemRegistryContract;

final class AttentionItemRegistry implements AttentionItemRegistryContract
{
    /**
     * @var list<AttentionItemProvider>
     */
    private array $providers = [];

    public function register(AttentionItemProvider $provider): void
    {
        $this->providers[] = $provider;
    }

    public function items(): array
    {
        $items = [];
        foreach ($this->providers as $provider) {
            foreach ($provider->items() as $item) {
                $items[] = $item;
            }
        }

        return $items;
    }
}
