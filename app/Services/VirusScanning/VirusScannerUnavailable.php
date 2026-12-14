<?php

namespace App\Services\VirusScanning;

use RuntimeException;

/**
 * The scan did not produce a verdict (clamd down, timed out, file too large
 * for clamd's StreamMaxLength, ...). Uploads must be refused, not accepted.
 */
class VirusScannerUnavailable extends RuntimeException {}
