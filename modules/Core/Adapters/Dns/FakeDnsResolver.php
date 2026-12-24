<?php

declare(strict_types=1);

namespace Modules\Core\Adapters\Dns;

use Modules\Core\Contracts\DnsResolver;

final class FakeDnsResolver implements DnsResolver
{
    /**
     * @var array<string, list<string>>
     */
    private array $records = [];

    /**
     * @param  list<string>  $ips
     */
    public function set(string $host, array $ips): self
    {
        $this->records[rtrim(strtolower($host), '.')] = $ips;

        return $this;
    }

    /**
     * @param  array<string, list<string>>  $map
     */
    public function map(array $map): self
    {
        foreach ($map as $host => $ips) {
            $this->set($host, $ips);
        }

        return $this;
    }

    public function reset(): void
    {
        $this->records = [];
    }

    public function resolve(string $host): array
    {
        return $this->records[rtrim(strtolower($host), '.')] ?? [];
    }
}
