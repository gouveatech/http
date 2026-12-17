<?php

declare(strict_types=1);

namespace GouveaTech\Http\Routing;

use InvalidArgumentException;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Route registration scope that composes prefixes, names, and middleware. */
final class RouteGroup
{
    /** @param list<MiddlewareInterface> $middlewares */
    public function __construct(
        private readonly Router $router,
        private readonly string $prefix,
        private readonly array $middlewares,
        private readonly string $namePrefix,
    ) {
    }

    /** @param callable|RequestHandlerInterface|ControllerAction $handler */
    public function get(string $path, mixed $handler): Route
    {
        return $this->add('GET', $path, $handler);
    }

    /** @param callable|RequestHandlerInterface|ControllerAction $handler */
    public function post(string $path, mixed $handler): Route
    {
        return $this->add('POST', $path, $handler);
    }

    /** @param callable|RequestHandlerInterface|ControllerAction $handler */
    public function put(string $path, mixed $handler): Route
    {
        return $this->add('PUT', $path, $handler);
    }

    /** @param callable|RequestHandlerInterface|ControllerAction $handler */
    public function patch(string $path, mixed $handler): Route
    {
        return $this->add('PATCH', $path, $handler);
    }

    /** @param callable|RequestHandlerInterface|ControllerAction $handler */
    public function delete(string $path, mixed $handler): Route
    {
        return $this->add('DELETE', $path, $handler);
    }

    /** @param callable|RequestHandlerInterface|ControllerAction $handler */
    public function head(string $path, mixed $handler): Route
    {
        return $this->add('HEAD', $path, $handler);
    }

    /** @param callable|RequestHandlerInterface|ControllerAction $handler */
    public function options(string $path, mixed $handler): Route
    {
        return $this->add('OPTIONS', $path, $handler);
    }

    /** @param list<MiddlewareInterface> $middlewares */
    public function group(
        string $prefix,
        callable $callback,
        array $middlewares = [],
        string $namePrefix = '',
    ): void {
        $combinedPrefix = $this->joinPrefix($this->prefix, $prefix);
        $combinedName = $this->joinName($this->namePrefix, $namePrefix);
        $callback(new self($this->router, $combinedPrefix, [...$this->middlewares, ...$middlewares], $combinedName));
    }

    /** @param mixed $handler */
    private function add(string $method, string $path, mixed $handler): Route
    {
        if (!is_callable($handler) && !$handler instanceof RequestHandlerInterface && !$handler instanceof ControllerAction) {
            throw new InvalidArgumentException('A route handler must be callable, a PSR-15 handler, or a ControllerAction.');
        }

        return $this->router->register(
            $method,
            $this->joinPrefix($this->prefix, $path),
            $handler,
            $this->middlewares,
            $this->namePrefix,
        );
    }

    private function joinPrefix(string $prefix, string $path): string
    {
        $left = trim($prefix, '/');
        $right = trim($path, '/');
        $joined = '/' . implode('/', array_filter([$left, $right], static fn (string $part): bool => $part !== ''));

        return $joined;
    }

    private function joinName(string $prefix, string $name): string
    {
        return implode('.', array_filter([trim($prefix, '.'), trim($name, '.')], static fn (string $part): bool => $part !== ''));
    }
}
