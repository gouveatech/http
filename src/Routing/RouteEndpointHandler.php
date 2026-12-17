<?php

declare(strict_types=1);

namespace GouveaTech\Http\Routing;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Invokes the handler explicitly attached to one matched route. */
final class RouteEndpointHandler implements RequestHandlerInterface
{
    /** @param array<string, string> $parameters */
    public function __construct(
        private readonly ControllerResolver $resolver,
        private readonly Route $route,
        private readonly array $parameters,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->resolver->handle(
            $this->route->handler,
            $request,
            $this->parameters,
            $this->route->routeName(),
        );
    }
}
