<?php

declare(strict_types=1);

namespace GouveaTech\Http\Exception;

use RuntimeException;
use Throwable;

/** An exception with a deliberately safe message intended for an HTTP response. */
class HttpException extends RuntimeException
{
    public function __construct(
        public readonly int $statusCode,
        public readonly string $publicMessage,
        ?Throwable $previous = null,
    ) {
        parent::__construct($publicMessage, 0, $previous);
    }
}
