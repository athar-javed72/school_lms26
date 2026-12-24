<?php

declare(strict_types=1);

namespace Modules\Core\Contracts;

interface DnsResolver
{
    /**
     * Resolve A and AAAA records for a hostname.
     *
     * @return list<string>
     */
    public function resolve(string $host): array;
}
