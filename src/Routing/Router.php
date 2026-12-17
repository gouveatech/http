<?php

declare(strict_types=1);

namespace GouveaTech\Http\Routing;

use GouveaTech\Http\Exception\BadRequestException;
use GouveaTech\Http\Exception\InvalidRouteException;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Http\Middleware\MiddlewareQueue;
use GouveaTech\Http\Support\RoutePath;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** A PSR-15 router with deterministic matching, route groups, and named URL generation. */
final class Router implements RequestHandlerInterface
{
    private const METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS'];

    /** @var list<Route> */
    private array $routes = [];

    /** @var array<string, Route> */
    private array $namedRoutes = [];

    public function __construct(
        private readonly ResponseFactory $responses,
        private readonly ControllerResolver $controllers,
    ) {
    }

    /** @param callable|RequestHandlerInterface|ControllerAction $handler */
    public function get(string $path, mixed $handler): Route
    {
        return $this->register('GET', $path, $handler);
    }

    /** @param callable|RequestHandlerInterface|ControllerAction $handler */
    public function post(string $path, mixed $handler): Route
    {
        return $this->register('POST', $path, $handler);
    }

    /** @param callable|RequestHandlerInterface|ControllerAction $handler */
    public function put(string $path, mixed $handler): Route
    {
        return $this->register('PUT', $path, $handler);
    }

    /** @param callable|RequestHandlerInterface|ControllerAction $handler */
    public function patch(string $path, mixed $handler): Route
    {
        return $this->register('PATCH', $path, $handler);
    }

    /** @param callable|RequestHandlerInterface|ControllerAction $handler */
    public function delete(string $path, mixed $handler): Route
    {
        return $this->register('DELETE', $path, $handler);
    }

    /** @param callable|RequestHandlerInterface|ControllerAction $handler */
    public function head(string $path, mixed $handler): Route
    {
        return $this->register('HEAD', $path, $handler);
    }

    /** @param callable|RequestHandlerInterface|ControllerAction $handler */
    public function options(string $path, mixed $handler): Route
    {
        return $this->register('OPTIONS', $path, $handler);
    }

    /** @param list<MiddlewareInterface> $middlewares */
    public function group(
        string $prefix,
        callable $callback,
        array $middlewares = [],
        string $namePrefix = '',
    ): void {
        $normalizedPrefix = $prefix === '' ? '' : RoutePath::definition($prefix)['path'];
        $callback(new RouteGroup($this, $normalizedPrefix, $middlewares, trim($namePrefix, '.')));
    }

    /**
     * @param mixed $handler
     * @param list<mixed> $middlewares
     */
    public function register(
        string $method,
        string $path,
        mixed $handler,
        array $middlewares = [],
        string $namePrefix = '',
    ): Route {
        if (!in_array($method, self::METHODS, true)) {
            throw new InvalidRouteException('Only GET, POST, PUT, PATCH, DELETE, HEAD, and OPTIONS routes are supported.');
        }
        if (!is_callable($handler) && !$handler instanceof RequestHandlerInterface && !$handler instanceof ControllerAction) {
            throw new InvalidRouteException('A route handler must be callable, a PSR-15 handler, or a ControllerAction.');
        }
        $validatedMiddlewares = [];
        foreach ($middlewares as $middleware) {
            if (!$middleware instanceof MiddlewareInterface) {
                throw new InvalidRouteException('Route middleware must implement PSR-15 MiddlewareInterface.');
            }
            $validatedMiddlewares[] = $middleware;
        }

        $definition = RoutePath::definition($path);
        foreach ($this->routes as $existing) {
            if ($existing->method === $method && $this->sameShape($existing->segments, $definition['segments'])) {
                throw new InvalidRouteException('Two routes cannot share the same method and path shape.');
            }
        }

        $route = new Route(
            $method,
            $definition['path'],
            $definition['segments'],
            $handler,
            $validatedMiddlewares,
            $namePrefix,
            function (Route $namedRoute, string $name): void {
                $this->nameRoute($namedRoute, $name);
            },
            count($this->routes),
        );
        $this->routes[] = $route;

        return $route;
    }

    /**
     * Build an origin-relative URL for a registered route.
     *
     * @param array<string, mixed> $parameters
     * @param array<string, mixed> $query
     */
    public function url(string $name, array $parameters = [], array $query = []): string
    {
        if (!isset($this->namedRoutes[$name])) {
            throw new InvalidArgumentException('The named route does not exist.');
        }
        $route = $this->namedRoutes[$name];
        $required = $route->parameterNames();
        if (array_diff(array_keys($parameters), $required) !== [] || array_diff($required, array_keys($parameters)) !== []) {
            throw new InvalidArgumentException('Named route parameters must match the route exactly.');
        }

        $segments = [];
        foreach ($route->segments as $segment) {
            if ($segment['type'] === 'static') {
                $segments[] = $segment['raw'];
                continue;
            }
            $value = $parameters[$segment['value']];
            if (!is_string($value) && !is_int($value)) {
                throw new InvalidArgumentException('Route parameter values must be strings or integers.');
            }
            $value = (string) $value;
            if ($value === '' || $value === '.' || $value === '..' || str_contains($value, '/') || str_contains($value, '\\')
                || preg_match('//u', $value) !== 1
                || preg_match('/[\x00-\x1f\x7f]/', $value) === 1
                || preg_match('/%(?:[a-f0-9]{2})/i', $value) === 1
            ) {
                throw new InvalidArgumentException('Route parameter value is not a safe path segment.');
            }
            $constraint = $route->constraints()[$segment['value']] ?? null;
            if ($constraint !== null && preg_match($constraint, $value) !== 1) {
                throw new InvalidArgumentException('Route parameter value does not satisfy its constraint.');
            }
            $segments[] = rawurlencode($value);
        }

        $url = '/' . implode('/', $segments);
        if ($query !== []) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }

        return $url;
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $method = $request->getMethod();
        $target = $request->getRequestTarget();
        if ($target === '*') {
            if ($method !== 'OPTIONS') {
                return $this->responses->text('Bad Request', 400);
            }

            return $this->optionsResponse($this->allMethods());
        }
        try {
            $segments = RoutePath::requestTarget($target);
        } catch (BadRequestException) {
            return $this->responses->text('Bad Request', 400);
        }
        if (!in_array($method, self::METHODS, true)) {
            return $this->responses->text('Not Implemented', 501);
        }

        $pathMatches = [];
        foreach ($this->orderedRoutes() as $route) {
            $parameters = $this->match($route, $segments);
            if ($parameters !== null) {
                $pathMatches[] = ['route' => $route, 'parameters' => $parameters];
            }
        }

        $selected = $this->select($pathMatches, $method);
        if ($selected === null && $method === 'HEAD') {
            $selected = $this->select($pathMatches, 'GET');
        }
        if ($selected !== null) {
            $routedRequest = $request
                ->withAttribute(Route::ATTRIBUTE_PARAMETERS, $selected['parameters'])
                ->withAttribute(Route::ATTRIBUTE_NAME, $selected['route']->routeName());
            $endpoint = new RouteEndpointHandler($this->controllers, $selected['route'], $selected['parameters']);
            $response = (new MiddlewareQueue($selected['route']->middlewares()))->handle($routedRequest, $endpoint);

            return $method === 'HEAD' ? $this->withoutBody($response) : $response;
        }

        if ($pathMatches === []) {
            $response = $this->responses->text('Not Found', 404);

            return $method === 'HEAD' ? $this->withoutBody($response) : $response;
        }
        $allowed = $this->allowedMethods($pathMatches);
        if ($method === 'OPTIONS') {
            return $this->optionsResponse($allowed);
        }

        $response = $this->responses->text('Method Not Allowed', 405, ['Allow' => implode(', ', $allowed)]);

        return $method === 'HEAD' ? $this->withoutBody($response) : $response;
    }

    /** @return list<Route> */
    public function routes(): array
    {
        return $this->routes;
    }

    private function nameRoute(Route $route, string $name): void
    {
        if (preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/D', $name) !== 1 || isset($this->namedRoutes[$name])) {
            throw new InvalidRouteException('Route names must be valid and unique.');
        }
        $route->setRouteName($name);
        $this->namedRoutes[$name] = $route;
    }

    /**
     * @param list<array{type: 'static'|'parameter', value: string, raw: string}> $left
     * @param list<array{type: 'static'|'parameter', value: string, raw: string}> $right
     */
    private function sameShape(array $left, array $right): bool
    {
        if (count($left) !== count($right)) {
            return false;
        }
        foreach ($left as $index => $segment) {
            if ($segment['type'] !== $right[$index]['type']) {
                return false;
            }
            if ($segment['type'] === 'static' && $segment['value'] !== $right[$index]['value']) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<string> $segments
     * @return array<string, string>|null
     */
    private function match(Route $route, array $segments): ?array
    {
        if (count($route->segments) !== count($segments)) {
            return null;
        }
        $parameters = [];
        foreach ($route->segments as $index => $segment) {
            $value = $segments[$index];
            if ($segment['type'] === 'static') {
                if ($segment['value'] !== $value) {
                    return null;
                }
                continue;
            }
            $constraint = $route->constraints()[$segment['value']] ?? null;
            if ($constraint !== null && @preg_match($constraint, $value) !== 1) {
                return null;
            }
            $parameters[$segment['value']] = $value;
        }

        return $parameters;
    }

    /**
     * @param list<array{route: Route, parameters: array<string, string>}> $matches
     * @return array{route: Route, parameters: array<string, string>}|null
     */
    private function select(array $matches, string $method): ?array
    {
        foreach ($matches as $match) {
            if ($match['route']->method === $method) {
                return $match;
            }
        }

        return null;
    }

    /** @return list<Route> */
    private function orderedRoutes(): array
    {
        $routes = $this->routes;
        usort($routes, static function (Route $left, Route $right): int {
            if (count($left->segments) !== count($right->segments)) {
                return count($right->segments) <=> count($left->segments);
            }
            $leftStatic = count(array_filter($left->segments, static fn (array $segment): bool => $segment['type'] === 'static'));
            $rightStatic = count(array_filter($right->segments, static fn (array $segment): bool => $segment['type'] === 'static'));
            if ($leftStatic !== $rightStatic) {
                return $rightStatic <=> $leftStatic;
            }
            foreach ($left->segments as $index => $segment) {
                $leftRank = $segment['type'] === 'static' ? 1 : 0;
                $rightRank = $right->segments[$index]['type'] === 'static' ? 1 : 0;
                if ($leftRank !== $rightRank) {
                    return $rightRank <=> $leftRank;
                }
            }

            return $left->registrationOrder <=> $right->registrationOrder;
        });

        return $routes;
    }

    /**
     * @param list<array{route: Route, parameters: array<string, string>}> $matches
     * @return list<string>
     */
    private function allowedMethods(array $matches): array
    {
        $methods = [];
        foreach ($matches as $match) {
            $methods[] = $match['route']->method;
        }
        if (in_array('GET', $methods, true)) {
            $methods[] = 'HEAD';
        }
        $methods[] = 'OPTIONS';
        $methods = array_values(array_unique($methods));
        sort($methods);

        return $methods;
    }

    /** @return list<string> */
    private function allMethods(): array
    {
        /** @var list<array{route: Route, parameters: array<string, string>}> $matches */
        $matches = [];
        foreach ($this->routes as $route) {
            $matches[] = ['route' => $route, 'parameters' => []];
        }

        return $this->allowedMethods($matches);
    }

    /** @param list<string> $methods */
    private function optionsResponse(array $methods): ResponseInterface
    {
        return $this->responses->empty(204, ['Allow' => implode(', ', $methods)]);
    }

    private function withoutBody(ResponseInterface $response): ResponseInterface
    {
        return $this->responses->withoutBody($response);
    }
}
