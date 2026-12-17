<?php

declare(strict_types=1);

namespace GouveaTech\Http\Kernel;

use GouveaTech\Core\Application\Application;
use GouveaTech\Core\Lifecycle\ExecutionScope;
use GouveaTech\Core\Lifecycle\WorkUnitType;
use GouveaTech\Http\Emitter\SapiResponseEmitter;
use GouveaTech\Http\Factory\SapiRequestFactory;
use GouveaTech\Http\Middleware\ErrorHandlingMiddleware;
use GouveaTech\Http\Middleware\MiddlewareQueue;
use GouveaTech\Http\Routing\Router;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

/** Executes each request inside the Core's HTTP work unit. */
final class HttpKernel implements RequestHandlerInterface
{
    public function __construct(
        private readonly Application $application,
        private readonly MiddlewareQueue $pipeline,
        private readonly Router $router,
        private readonly ErrorHandlingMiddleware $errors,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->application->run(
            WorkUnitType::HTTP_REQUEST,
            fn (ExecutionScope $scope): ResponseInterface => $this->pipeline->handle($request, $this->router),
            'http.request',
        );
    }

    /** Keep stream emission inside the HTTP scope so scoped response resources remain valid through output. */
    public function handleAndEmit(ServerRequestInterface $request, SapiResponseEmitter $emitter): ResponseInterface
    {
        return $this->application->run(
            WorkUnitType::HTTP_REQUEST,
            function (ExecutionScope $scope) use ($request, $emitter): ResponseInterface {
                $response = $this->pipeline->handle($request, $this->router);
                $emitter->emit($response, $request->getMethod());

                return $response;
            },
            'http.request',
        );
    }

    /** Build, dispatch, and emit a SAPI request within one Core scope, including malformed-input handling. */
    public function handleGlobalsAndEmit(SapiRequestFactory $requests, SapiResponseEmitter $emitter): ResponseInterface
    {
        return $this->application->run(
            WorkUnitType::HTTP_REQUEST,
            function (ExecutionScope $scope) use ($requests, $emitter): ResponseInterface {
                $method = is_string($_SERVER['REQUEST_METHOD'] ?? null) ? $_SERVER['REQUEST_METHOD'] : 'GET';
                try {
                    $request = $requests->fromGlobals();
                    $method = $request->getMethod();
                    $response = $this->pipeline->handle($request, $this->router);
                } catch (Throwable $failure) {
                    $response = $this->errors->responseFor($failure);
                }
                $emitter->emit($response, $method);

                return $response;
            },
            'http.request',
        );
    }
}
