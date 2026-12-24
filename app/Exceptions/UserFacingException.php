<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * An expected business outcome whose message has been deliberately written
 * for a platform user. Unexpected exceptions must never be shown directly.
 */
class UserFacingException extends RuntimeException
{
}
