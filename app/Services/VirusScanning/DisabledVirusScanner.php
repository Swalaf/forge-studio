<?php

namespace App\Services\VirusScanning;

/**
 * Used when CLAMAV_ENABLED is false (local development and tests). The
 * production readiness check refuses to pass while this is active.
 */
class DisabledVirusScanner implements VirusScanner
{
    public function scan(string $path): ScanResult
    {
        return ScanResult::clean();
    }
}
