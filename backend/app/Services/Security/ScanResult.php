<?php

namespace App\Services\Security;

class ScanResult
{
    public function __construct(
        public readonly bool $clean,
        public readonly string $scanner,
        public readonly ?string $threat = null,
    ) {}
}
