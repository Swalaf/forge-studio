<?php

namespace App\Services\VirusScanning;

interface VirusScanner
{
    /**
     * Scan a local file.
     *
     * @throws VirusScannerUnavailable when the file could not be scanned, so callers can fail closed.
     */
    public function scan(string $path): ScanResult;
}
