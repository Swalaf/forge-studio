<?php

namespace App\Rules;

use App\Services\VirusScanning\VirusScanner;
use App\Services\VirusScanning\VirusScannerUnavailable;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;

/**
 * Rejects uploads that ClamAV flags, and fails closed: a file that could not
 * be scanned is refused rather than stored unchecked.
 */
class VirusFree implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            return;
        }

        $context = [
            'attribute' => $attribute,
            'filename' => $value->getClientOriginalName(),
            'user_id' => auth()->id(),
        ];

        try {
            $result = app(VirusScanner::class)->scan((string) $value->getRealPath());
        } catch (VirusScannerUnavailable $e) {
            Log::error('Upload rejected because it could not be virus scanned.', $context + ['reason' => $e->getMessage()]);
            $fail('The file could not be checked for viruses, so it was not accepted. Please try again in a few minutes.');

            return;
        }

        if ($result->infected) {
            Log::warning('Upload rejected because it contains malware.', $context + ['signature' => $result->signature]);
            $fail("The file was rejected because the virus scanner found malware ({$result->signature}).");
        }
    }
}
