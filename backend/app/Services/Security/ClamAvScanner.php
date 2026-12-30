<?php

namespace App\Services\Security;

use RuntimeException;

/**
 * Minimal ClamAV daemon client speaking the INSTREAM protocol.
 * Configure host/port via security.clamav_host / security.clamav_port.
 */
class ClamAvScanner implements MalwareScanner
{
    public function __construct(
        protected string $host = '127.0.0.1',
        protected int $port = 3310,
        protected int $timeout = 30,
    ) {}

    public function name(): string
    {
        return 'clamav';
    }

    public function scan(string $absolutePath): ScanResult
    {
        $socket = @fsockopen($this->host, $this->port, $errno, $errstr, 5);

        if (! $socket) {
            throw new RuntimeException("Unable to connect to ClamAV at {$this->host}:{$this->port} ({$errstr})");
        }

        stream_set_timeout($socket, $this->timeout);

        try {
            fwrite($socket, "zINSTREAM\0");

            $handle = fopen($absolutePath, 'rb');

            if ($handle === false) {
                throw new RuntimeException('Unable to read file for malware scanning.');
            }

            try {
                while (! feof($handle)) {
                    $chunk = fread($handle, 65536);

                    if ($chunk === false || $chunk === '') {
                        break;
                    }

                    fwrite($socket, pack('N', strlen($chunk)).$chunk);
                }
            } finally {
                fclose($handle);
            }

            fwrite($socket, pack('N', 0));

            $response = '';

            while (! feof($socket)) {
                $line = fgets($socket, 4096);

                if ($line === false) {
                    break;
                }

                $response .= $line;

                if (str_contains($response, "\n")) {
                    break;
                }
            }

            $response = trim($response);

            if (str_contains($response, 'FOUND')) {
                $threat = trim(str_replace(['stream:', 'FOUND'], '', $response));

                return new ScanResult(false, $this->name(), $threat !== '' ? $threat : 'malware_detected');
            }

            if (str_contains($response, 'OK')) {
                return new ScanResult(true, $this->name());
            }

            throw new RuntimeException('Unexpected ClamAV response: '.substr($response, 0, 200));
        } finally {
            fclose($socket);
        }
    }
}
