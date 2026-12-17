<?php

declare(strict_types=1);

namespace GouveaTech\Http\Routing;

use GouveaTech\Http\Exception\HttpException;
use InvalidArgumentException;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Resolves only route declarations supplied by application code. */
final class ControllerResolver
{
    public function __construct(private readonly ContainerInterface $container)
    {
    }

    /**
     * @param mixed $handler
     * @param array<string, string> $parameters
     */
    public function handle(
        mixed $handler,
        ServerRequestInterface $request,
        array $parameters,
        ?string $routeName,
    ): ResponseInterface {
        $request = $request
            ->withAttribute(Route::ATTRIBUTE_PARAMETERS, $parameters)
            ->withAttribute(Route::ATTRIBUTE_NAME, $routeName);

        if ($handler instanceof RequestHandlerInterface) {
            $response = $handler->handle($request);
        } elseif ($handler instanceof ControllerAction) {
            $controller = $this->container->get($handler->serviceId);
            if (!is_object($controller) || !is_callable([$controller, $handler->method])) {
                throw new InvalidArgumentException('The registered controller action is not callable.');
            }
            $response = $controller->{$handler->method}($request, $parameters);
        } elseif (is_callable($handler)) {
            $response = $handler($request, $parameters);
        } else {
            throw new InvalidArgumentException('The route handler is not callable.');
        }

        if (!$response instanceof ResponseInterface) {
            throw new HttpException(500, 'Internal Server Error');
        }

        return $response;
    }
}
