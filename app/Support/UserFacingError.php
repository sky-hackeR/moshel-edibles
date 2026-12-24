<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Throwable;

final class UserFacingError
{
    /**
     * Keep diagnostic detail in the application log without putting it in a
     * toast, API response, or error page.
     */
    public static function log(Throwable $exception, string $operation, array $context = []): void
    {
        Log::error($operation, array_merge($context, [
            'exception_class' => $exception::class,
            'exception_message' => $exception->getMessage(),
            'exception' => $exception,
        ]));
    }
}
