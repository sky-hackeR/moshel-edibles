<?php

namespace App\Exceptions;

use RuntimeException;

class IdempotencyConflictException extends RuntimeException
{
    public function __construct(
        public string $scope,
        public string $key,
        public ?int $resourceId = null,
        string $message = 'This request is already being processed.'
    ) {
        parent::__construct($message);
    }
}
