<?php

declare(strict_types=1);

namespace GouveaTech\Http\Examples\Web;

use GouveaTech\Core\Container\Container;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class RequestContextMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly Container $container)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $context = $this->container->get(DemoRequestContext::class);

        return $handler->handle($request->withAttribute('demo.request_id', $context->id));
    }
}
