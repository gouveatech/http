<?php

declare(strict_types=1);

namespace GouveaTech\Http\Middleware;

use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Applies PSR-15 middleware in declaration order and returns responses in reverse order. */
final class MiddlewareQueue
{
    /** @var list<MiddlewareInterface> */
    private array $middlewares;

    /** @param list<mixed> $middlewares */
    public function __construct(array $middlewares = [])
    {
        $validated = [];
        foreach ($middlewares as $middleware) {
            if (!$middleware instanceof MiddlewareInterface) {
                throw new InvalidArgumentException('Every middleware must implement PSR-15 MiddlewareInterface.');
            }
            $validated[] = $middleware;
        }
        $this->middlewares = $validated;
    }

    /** @param list<mixed> $middlewares */
    public function append(array $middlewares): self
    {
        $validated = [];
        foreach ($middlewares as $middleware) {
            if (!$middleware instanceof MiddlewareInterface) {
                throw new InvalidArgumentException('Every middleware must implement PSR-15 MiddlewareInterface.');
            }
            $validated[] = $middleware;
        }
        array_push($this->middlewares, ...$validated);

        return $this;
    }

    public function handle(ServerRequestInterface $request, RequestHandlerInterface $terminal): ResponseInterface
    {
        $handler = $terminal;
        foreach (array_reverse($this->middlewares) as $middleware) {
            $handler = new MiddlewareHandler($middleware, $handler);
        }

        return $handler->handle($request);
    }

    /** @return list<MiddlewareInterface> */
    public function all(): array
    {
        return $this->middlewares;
    }
}
