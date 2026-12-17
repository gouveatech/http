<?php

declare(strict_types=1);

namespace GouveaTech\Http\Tests\Integration;

use GouveaTech\Core\Application\Application;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Container\Lifetime;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Http\Emitter\SapiResponseEmitter;
use GouveaTech\Http\Provider\HttpServiceProvider;
use GouveaTech\Http\Routing\ControllerAction;
use GouveaTech\Http\Routing\Router;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class CoreHttpIntegrationTest extends TestCase
{
    public function testCoreScopesAreDistinctAndClosedAfterSuccessAndFailure(): void
    {
        RequestScopeMarker::$sequence = 0;
        $factory = new Psr17Factory();
        $application = new Application(new ConfigRepository());
        $container = $application->container();
        $servicesAvailableDuringRouteSetup = false;
        $container->bind(RequestScopeMarker::class, lifetime: Lifetime::SCOPED);
        $container->instance(ScopedController::class, new ScopedController($container));
        $provider = new HttpServiceProvider(configureRoutes: static function (Router $router, Container $container) use (&$servicesAvailableDuringRouteSetup): void {
            $servicesAvailableDuringRouteSetup = $container->get(Router::class) === $router
                && $container->get(ResponseFactory::class) instanceof ResponseFactory;
            $router->get('/scope', new ControllerAction(ScopedController::class, 'show'));
            $router->get('/failure', static function (): never { throw new \RuntimeException('synthetic handler failure'); });
        }, psr17Factory: $factory);
        $application->registerProvider($provider);
        $application->boot();

        try {
            $kernel = $provider->kernel();
            $first = $kernel->handle($factory->createServerRequest('GET', 'http://localhost/scope'));
            $second = $kernel->handle($factory->createServerRequest('GET', 'http://localhost/scope'));
            $emittedInsideScope = false;
            $emitter = new SapiResponseEmitter(
                static function (int $status) use (&$emittedInsideScope, $container): void {
                    $emittedInsideScope = $status === 200 && $container->currentScope()?->type->value === 'http_request';
                },
                static function (string $header, bool $replace): void {},
                static function (string $chunk): void {},
            );
            $kernel->handleAndEmit($factory->createServerRequest('GET', 'http://localhost/scope'), $emitter);
            $failure = $kernel->handle($factory->createServerRequest('GET', 'http://localhost/failure'));
        } finally {
            $application->shutdown();
        }

        self::assertSame('1:http_request', (string) $first->getBody());
        self::assertSame('2:http_request', (string) $second->getBody());
        self::assertTrue($servicesAvailableDuringRouteSetup);
        self::assertTrue($emittedInsideScope);
        self::assertSame(500, $failure->getStatusCode());
        self::assertSame(0, $container->activeScopeCount());
        self::assertNull($container->currentScope());
    }
}

final class RequestScopeMarker
{
    public static int $sequence = 0;
    public readonly int $id;

    public function __construct()
    {
        $this->id = ++self::$sequence;
    }
}

final class ScopedController
{
    public function __construct(private readonly Container $container)
    {
    }

    /** @param array<string, string> $parameters */
    public function show(ServerRequestInterface $request, array $parameters): ResponseInterface
    {
        $marker = $this->container->get(RequestScopeMarker::class);
        $scope = $this->container->currentScope();
        $responseFactory = $this->container->get(ResponseFactory::class);

        return $responseFactory->text($marker->id . ':' . $scope->type->value);
    }
}
