<?php

namespace App\Exceptions;

use RuntimeException;

class IdempotencyPayloadMismatchException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('This idempotency key has already been used for a different request.');
    }
}
