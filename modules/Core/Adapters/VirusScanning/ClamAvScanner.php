<?php

declare(strict_types=1);

namespace Modules\Core\Adapters\VirusScanning;

use Modules\Core\Contracts\VirusScanner;
use RuntimeException;

final class ClamAvScanner implements VirusScanner
{
    public function __construct(
        private readonly string $host,
        private readonly int $port = 3310,
        private readonly int $timeout = 10,
    ) {}

    public function scan(string $absolutePath): bool
    {
        if (! is_file($absolutePath) || ! is_readable($absolutePath)) {
            throw new RuntimeException("File [{$absolutePath}] cannot be read for virus scanning.");
        }

        $socket = @stream_socket_client(
            "tcp://{$this->host}:{$this->port}",
            $errorCode,
            $errorMessage,
            $this->timeout,
        );

        if ($socket === false) {
            throw new RuntimeException("ClamAV connection failed ({$errorCode}): {$errorMessage}");
        }

        stream_set_timeout($socket, $this->timeout);

        try {
            fwrite($socket, "zINSTREAM\0");

            $handle = fopen($absolutePath, 'rb');
            if ($handle === false) {
                throw new RuntimeException("Unable to open [{$absolutePath}] for scanning.");
            }

            try {
                while (! feof($handle)) {
                    $chunk = fread($handle, 8192);
                    if ($chunk === false || $chunk === '') {
                        continue;
                    }

                    fwrite($socket, pack('N', strlen($chunk)).$chunk);
                }
            } finally {
                fclose($handle);
            }

            fwrite($socket, pack('N', 0));
            $response = trim((string) stream_get_contents($socket));
        } finally {
            fclose($socket);
        }

        if (str_contains($response, 'OK')) {
            return true;
        }

        if (str_contains($response, 'FOUND')) {
            return false;
        }

        throw new RuntimeException("Unexpected ClamAV response: {$response}");
    }
}
