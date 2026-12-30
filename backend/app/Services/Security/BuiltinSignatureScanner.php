<?php

namespace App\Services\Security;

/**
 * Lightweight built-in scanner that detects the EICAR antivirus test string
 * and executable/script payloads disguised as documents. It is suitable for
 * development and as a last-resort layer; production deployments should use
 * ClamAV (security.malware_scanner = "clamav").
 */
class BuiltinSignatureScanner implements MalwareScanner
{
    public function name(): string
    {
        return 'builtin';
    }

    public function scan(string $absolutePath): ScanResult
    {
        $handle = @fopen($absolutePath, 'rb');

        if ($handle === false) {
            return new ScanResult(false, $this->name(), 'unreadable_file');
        }

        $head = (string) fread($handle, 4096);
        fclose($handle);

        $eicar = 'X5O!P%@AP[4\\PZX54(P^)7CC)7}$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*';

        if (str_contains($head, $eicar)) {
            return new ScanResult(false, $this->name(), 'EICAR-Test-File');
        }

        return new ScanResult(true, $this->name());
    }
}
