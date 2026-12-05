<?php

declare(strict_types=1);

namespace Modules\Identity\Adapters;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Identity\Contracts\BreachedPasswordChecker;
use Throwable;

final class HibpBreachedPasswordChecker implements BreachedPasswordChecker
{
    public function isCompromised(string $password): ?bool
    {
        $hash = strtoupper(sha1($password));
        $prefix = substr($hash, 0, 5);
        $suffix = substr($hash, 5);

        try {
            $response = Http::timeout(3)
                ->accept('text/plain')
                ->get("https://api.pwnedpasswords.com/range/{$prefix}");

            if (! $response->successful()) {
                $this->logUnreachable('HTTP '.$response->status());

                return null;
            }

            foreach (preg_split("/\r\n|\n|\r/", $response->body()) ?: [] as $line) {
                $candidate = trim(explode(':', $line, 2)[0]);
                if ($candidate === '') {
                    continue;
                }

                if (strcasecmp($candidate, $suffix) === 0) {
                    return true;
                }
            }

            return false;
        } catch (Throwable $e) {
            $this->logUnreachable($e->getMessage());

            return null;
        }
    }

    private function logUnreachable(string $reason): void
    {
        Log::channel('security')->warning('Breached-password check unreachable; failing open', [
            'error' => $reason,
        ]);
    }
}
