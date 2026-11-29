<?php

namespace App\Services\Licensing;

use RuntimeException;

/**
 * A licence-server refusal with a stable machine-readable code that
 * installed scripts can branch on (e.g. "activation_limit_reached").
 */
class LicenseServerException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message, public readonly int $status = 403)
    {
        parent::__construct($message);
    }
}
