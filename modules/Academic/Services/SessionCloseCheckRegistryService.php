<?php

declare(strict_types=1);

namespace Modules\Academic\Services;

use Modules\Academic\Contracts\SessionCloseCheck;
use Modules\Academic\Contracts\SessionCloseCheckRegistry;
use Modules\Academic\Models\AcademicSession;

final class SessionCloseCheckRegistryService implements SessionCloseCheckRegistry
{
    /** @var array<string, SessionCloseCheck> */
    private array $checks = [];

    public function register(SessionCloseCheck $check): void
    {
        $this->checks[$check->key()] = $check;
    }

    public function all(): array
    {
        return array_values($this->checks);
    }

    public function run(AcademicSession $session): array
    {
        $results = [];
        foreach ($this->checks as $check) {
            $results[] = $check->check($session);
        }

        return $results;
    }
}
