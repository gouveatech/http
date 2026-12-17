<?php

declare(strict_types=1);

namespace GouveaTech\Http\Tests\Integration;

use GouveaTech\Core\Application\Application;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Container\Lifetime;
use GouveaTech\Core\Provider\ServiceProvider;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Http\Emitter\SapiResponseEmitter;
use GouveaTech\Http\Middleware\MiddlewareQueue;
use GouveaTech\Http\Provider\HttpServiceProvider;
use GouveaTech\Http\Routing\ControllerAction;
use GouveaTech\Http\Routing\Router;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use LogicException;
use Fiber;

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

    public function testInterleavedRequestsKeepSeparateScopesAndMiddlewareQueueFreezesAtBoot(): void
    {
        RequestScopeMarker::$sequence = 0;
        $factory = new Psr17Factory();
        $application = new Application(new ConfigRepository());
        $container = $application->container();
        $container->bind(RequestScopeMarker::class, lifetime: Lifetime::SCOPED);
        $events = (object) ['before' => 0, 'after' => 0];
        $middleware = new class($events) implements MiddlewareInterface {
            public function __construct(private object $events) {}
            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                $this->events->before++;
                $response = $handler->handle($request);
                $this->events->after++;
                return $response;
            }
        };
        $provider = new HttpServiceProvider(
            configureRoutes: static function (Router $router, Container $container): void {
                $responses = $container->get(ResponseFactory::class);
                $router->get('/pause', static function () use ($container, $responses): ResponseInterface {
                    $before = $container->get(RequestScopeMarker::class)->id;
                    Fiber::suspend();
                    $after = $container->get(RequestScopeMarker::class)->id;
                    return $responses->text($before . ':' . $after);
                });
            },
            psr17Factory: $factory,
        );
        $application->registerProvider($provider);
        $application->registerProvider(new class($middleware) implements ServiceProvider {
            public function __construct(private MiddlewareInterface $middleware) {}
            public function id(): string { return 'test.append-global-middleware'; }
            public function dependencies(): array { return []; }
            public function register(Container $container, ConfigRepository $configuration): void
            {
                $container->get(MiddlewareQueue::class)->append([$this->middleware]);
            }
            public function boot(Application $application): void {}
            public function shutdown(Application $application): void {}
        });
        $application->boot();
        $queue = $container->get(MiddlewareQueue::class);
        $kernel = $provider->kernel();
        $first = new Fiber(static fn (): ResponseInterface => $kernel->handle($factory->createServerRequest('GET', 'http://localhost/pause')));
        $second = new Fiber(static fn (): ResponseInterface => $kernel->handle($factory->createServerRequest('GET', 'http://localhost/pause')));

        try {
            self::assertTrue($queue->isFrozen());
            $middlewareCount = count($queue->all());
            try {
                $queue->append([$middleware]);
                self::fail('The global middleware queue was mutable after boot.');
            } catch (LogicException) {
                self::assertSame($middlewareCount, count($queue->all()));
            }

            $first->start();
            $second->start();
            self::assertSame(2, $events->before);
            self::assertSame(2, $container->activeScopeCount());
            $first->resume();
            $second->resume();
            $firstBody = (string) $first->getReturn()->getBody();
            $secondBody = (string) $second->getReturn()->getBody();
            [$firstBefore, $firstAfter] = array_map('intval', explode(':', $firstBody));
            [$secondBefore, $secondAfter] = array_map('intval', explode(':', $secondBody));

            self::assertSame($firstBefore, $firstAfter);
            self::assertSame($secondBefore, $secondAfter);
            self::assertNotSame($firstBefore, $secondBefore);
            self::assertSame(2, $events->after);
            self::assertSame($middlewareCount, count($queue->all()));
            self::assertSame(0, $container->activeScopeCount());
        } finally {
            foreach ([$first, $second] as $fiber) {
                if ($fiber->isStarted() && !$fiber->isTerminated()) {
                    $fiber->resume();
                }
            }
            $application->shutdown();
        }
    }

    public function testReentrantDispatchRestoresTheOuterHttpScope(): void
    {
        RequestScopeMarker::$sequence = 0;
        $factory = new Psr17Factory();
        $application = new Application(new ConfigRepository());
        $container = $application->container();
        $container->bind(RequestScopeMarker::class, lifetime: Lifetime::SCOPED);
        $container->instance(ScopedController::class, new ScopedController($container));
        $kernel = null;
        $provider = new HttpServiceProvider(
            configureRoutes: static function (Router $router, Container $container) use (&$kernel, $factory): void {
                $responses = $container->get(ResponseFactory::class);
                $router->get('/inner', new ControllerAction(ScopedController::class, 'show'));
                $router->get('/outer', static function () use (&$kernel, $container, $factory, $responses): ResponseInterface {
                    $outerBefore = $container->get(RequestScopeMarker::class)->id;
                    $inner = $kernel->handle($factory->createServerRequest('GET', 'http://localhost/inner'));
                    $outerAfter = $container->get(RequestScopeMarker::class)->id;
                    return $responses->text($outerBefore . '|' . (string) $inner->getBody() . '|' . $outerAfter);
                });
            },
            psr17Factory: $factory,
        );
        $application->registerProvider($provider);
        $application->boot();
        $kernel = $provider->kernel();

        try {
            $response = $kernel->handle($factory->createServerRequest('GET', 'http://localhost/outer'));
            $parts = explode('|', (string) $response->getBody());

            self::assertSame(3, count($parts));
            self::assertSame($parts[0], $parts[2]);
            self::assertNotSame($parts[0], explode(':', $parts[1])[0]);
            self::assertSame('http_request', explode(':', $parts[1])[1]);
            self::assertSame(0, $container->activeScopeCount());
            self::assertNull($container->currentScope());
        } finally {
            $application->shutdown();
        }
    }

    public function testEmissionFailurePropagatesWithoutReplacementAndClosesHttpScope(): void
    {
        $factory = new Psr17Factory();
        $application = new Application(new ConfigRepository());
        $container = $application->container();
        $provider = new HttpServiceProvider(
            configureRoutes: static function (Router $router, Container $container): void {
                $responses = $container->get(ResponseFactory::class);
                $router->get('/body', static fn () => $responses->text('partial-body'));
            },
            psr17Factory: $factory,
        );
        $application->registerProvider($provider);
        $application->boot();
        $kernel = $provider->kernel();
        $statusCalls = 0;
        $output = '';
        $emitter = new SapiResponseEmitter(
            static function (int $status) use (&$statusCalls): void { $statusCalls++; },
            static function (string $header, bool $replace): void {},
            static function (string $chunk) use (&$output): never {
                $output .= $chunk;
                throw new \RuntimeException('synthetic output failure');
            },
        );

        try {
            try {
                $kernel->handleAndEmit($factory->createServerRequest('GET', 'http://localhost/body'), $emitter);
                self::fail('The emitter output exception was swallowed.');
            } catch (\RuntimeException $failure) {
                self::assertSame('synthetic output failure', $failure->getMessage());
            }

            self::assertSame('partial-body', $output);
            self::assertSame(1, $statusCalls);
            self::assertSame(0, $container->activeScopeCount());
            self::assertNull($container->currentScope());
        } finally {
            $application->shutdown();
        }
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
