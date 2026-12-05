<?php

declare(strict_types=1);

namespace Modules\Identity\Adapters;

use Illuminate\Support\Facades\Log;
use Modules\Identity\Contracts\BreachedPasswordChecker;

final class FakeBreachedPasswordChecker implements BreachedPasswordChecker
{
    /** @var list<string> */
    private array $compromised = [];

    private bool $reachable = true;

    /**
     * @param  list<string>  $compromised
     */
    public function setCompromised(array $compromised): void
    {
        $this->compromised = $compromised;
    }

    public function markCompromised(string $password): void
    {
        if (! in_array($password, $this->compromised, true)) {
            $this->compromised[] = $password;
        }
    }

    public function setReachable(bool $reachable): void
    {
        $this->reachable = $reachable;
    }

    public function isCompromised(string $password): ?bool
    {
        if (! $this->reachable) {
            Log::channel('security')->warning('Breached-password check unreachable; failing open', [
                'error' => 'Fake checker configured as unreachable',
            ]);

            return null;
        }

        return in_array($password, $this->compromised, true);
    }
}
