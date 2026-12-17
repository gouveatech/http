<?php

declare(strict_types=1);

namespace GouveaTech\Http\Middleware;

use Closure;
use GouveaTech\Http\Exception\HttpException;
use GouveaTech\Http\Factory\ResponseFactory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

/** Converts uncaught handler failures to safe HTTP responses and optionally reports them. */
final class ErrorHandlingMiddleware implements MiddlewareInterface
{
    private ?Closure $reporter;

    public function __construct(
        private readonly ResponseFactory $responses,
        private readonly bool $debug = false,
        ?callable $reporter = null,
    ) {
        $this->reporter = $reporter === null ? null : Closure::fromCallable($reporter);
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        try {
            return $handler->handle($request);
        } catch (Throwable $failure) {
            $response = $this->responseFor($failure);

            return $request->getMethod() === 'HEAD' ? $this->responses->withoutBody($response) : $response;
        }
    }

    public function responseFor(Throwable $failure): ResponseInterface
    {
        if ($this->reporter !== null) {
            try {
                ($this->reporter)($failure);
            } catch (Throwable) {
                // Reporting must not replace the safe response or disclose a second failure.
            }
        }

        if ($failure instanceof HttpException) {
            return $this->responses->text($failure->publicMessage, $failure->statusCode);
        }

        if ($this->debug) {
            return $this->responses->text($failure->getMessage(), 500);
        }

        return $this->responses->text('Internal Server Error', 500);
    }
}
