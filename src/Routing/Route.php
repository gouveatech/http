<?php

declare(strict_types=1);

namespace GouveaTech\Http\Routing;

use Closure;
use GouveaTech\Http\Exception\InvalidRouteException;
use Psr\Http\Server\MiddlewareInterface;

/** Mutable fluent configuration returned by route registration. */
final class Route
{
    public const ATTRIBUTE_PARAMETERS = 'gouveatech.http.route_parameters';
    public const ATTRIBUTE_NAME = 'gouveatech.http.route_name';

    /** @var array<string, string> */
    private array $constraints = [];

    /** @var list<MiddlewareInterface> */
    private array $middlewares;

    private ?string $routeName = null;

    /**
     * @param list<array{type: 'static'|'parameter', value: string, raw: string}> $segments
     * @param callable|\Psr\Http\Server\RequestHandlerInterface|ControllerAction $handler
     * @param list<MiddlewareInterface> $middlewares
     * @param Closure(Route, string): void $nameRegistrar
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $segments,
        public readonly mixed $handler,
        array $middlewares,
        private readonly string $namePrefix,
        private readonly Closure $nameRegistrar,
        public readonly int $registrationOrder,
    ) {
        $this->middlewares = $middlewares;
    }

    public function where(string $parameter, string $pattern): self
    {
        if (!in_array($parameter, $this->parameterNames(), true)
            || $pattern === '' || strlen($pattern) > 256 || str_contains($pattern, '~')
            || preg_match('/[\x00-\x1f\x7f]/', $pattern) === 1
        ) {
            throw new InvalidRouteException('The route constraint is invalid or references an unknown parameter.');
        }

        $regex = '~(*LIMIT_MATCH=10000)(*LIMIT_DEPTH=1000)\A(?:' . $pattern . ')\z~u';
        if (@preg_match($regex, '') === false) {
            throw new InvalidRouteException('The route constraint is not a valid regular expression.');
        }

        $this->constraints[$parameter] = $regex;

        return $this;
    }

    public function whereNumber(string $parameter): self
    {
        return $this->where($parameter, '[0-9]+');
    }

    public function whereAlpha(string $parameter): self
    {
        return $this->where($parameter, '[A-Za-z]+');
    }

    public function whereSlug(string $parameter): self
    {
        return $this->where($parameter, '[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*');
    }

    public function name(string $name): self
    {
        $fullName = $this->namePrefix === '' ? $name : trim($this->namePrefix, '.') . '.' . $name;
        ($this->nameRegistrar)($this, $fullName);

        return $this;
    }

    /** @param MiddlewareInterface ...$middlewares */
    public function middleware(MiddlewareInterface ...$middlewares): self
    {
        array_push($this->middlewares, ...$middlewares);

        return $this;
    }

    /** @return list<string> */
    public function parameterNames(): array
    {
        $names = [];
        foreach ($this->segments as $segment) {
            if ($segment['type'] === 'parameter') {
                $names[] = $segment['value'];
            }
        }

        return $names;
    }

    /** @return array<string, string> */
    public function constraints(): array
    {
        return $this->constraints;
    }

    /** @return list<MiddlewareInterface> */
    public function middlewares(): array
    {
        return $this->middlewares;
    }

    public function routeName(): ?string
    {
        return $this->routeName;
    }

    public function setRouteName(string $name): void
    {
        $this->routeName = $name;
    }
}
