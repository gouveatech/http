<?php

declare(strict_types=1);

namespace GouveaTech\Http\Tests\Unit;

use GouveaTech\Core\Container\Container;
use GouveaTech\Http\Exception\InvalidRouteException;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Http\Routing\ControllerResolver;
use GouveaTech\Http\Routing\Router;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class RouterTest extends TestCase
{
    private Psr17Factory $factory;
    private ResponseFactory $responses;
    private Router $router;

    protected function setUp(): void
    {
        $this->factory = new Psr17Factory();
        $this->responses = new ResponseFactory($this->factory, $this->factory);
        $this->router = new Router($this->responses, new ControllerResolver(new Container()));
    }

    public function testDynamicConstraintAndNamedUrl(): void
    {
        $this->router->get('/users/{id}', fn ($request, array $parameters) => $this->responses->json($parameters))
            ->whereNumber('id')->name('users.show');

        $response = $this->router->handle($this->factory->createServerRequest('GET', 'http://localhost/users/42'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{"id":"42"}', (string) $response->getBody());
        self::assertSame('/users/42?tab=profile', $this->router->url('users.show', ['id' => '42'], ['tab' => 'profile']));
        self::assertSame(404, $this->router->handle($this->factory->createServerRequest('GET', 'http://localhost/users/nope'))->getStatusCode());
    }

    public function testStaticRouteWinsRegardlessOfRegistrationOrder(): void
    {
        $this->router->get('/items/{slug}', fn () => $this->responses->text('dynamic'));
        $this->router->get('/items/new', fn () => $this->responses->text('static'));

        $response = $this->router->handle($this->factory->createServerRequest('GET', 'http://localhost/items/new'));

        self::assertSame('static', (string) $response->getBody());
    }

    public function testDuplicateRouteShapeIsRejected(): void
    {
        $this->router->get('/items/{id}', fn () => $this->responses->empty());

        $this->expectException(InvalidRouteException::class);
        $this->router->get('/items/{slug}', fn () => $this->responses->empty());
    }

    public function testMethodNotAllowedContainsDeterministicAllowHeader(): void
    {
        $this->router->get('/items', fn () => $this->responses->empty());
        $this->router->post('/items', fn () => $this->responses->empty());

        $response = $this->router->handle($this->factory->createServerRequest('DELETE', 'http://localhost/items'));

        self::assertSame(405, $response->getStatusCode());
        self::assertSame('GET, HEAD, OPTIONS, POST', $response->getHeaderLine('Allow'));
    }

    public function testHeadUsesGetAndSuppressesBody(): void
    {
        $this->router->get('/status', fn () => $this->responses->text('ready'));

        $response = $this->router->handle($this->factory->createServerRequest('HEAD', 'http://localhost/status'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('5', $response->getHeaderLine('Content-Length'));
        self::assertSame('', (string) $response->getBody());
    }

    public function testExplicitHeadRouteTakesPrecedenceOverStaticGetFallback(): void
    {
        $this->router->head('/{name}', fn () => $this->responses->text('', 200, ['X-Selected-Route' => 'head']));
        $this->router->get('/login', fn () => $this->responses->text('login', 200, ['X-Selected-Route' => 'get']));

        $response = $this->router->handle($this->factory->createServerRequest('HEAD', 'http://localhost/login'));

        self::assertSame('head', $response->getHeaderLine('X-Selected-Route'));
        self::assertSame('', (string) $response->getBody());
    }

    public function testOptionsIsAutomaticAndReportsAllowedMethods(): void
    {
        $this->router->get('/status', fn () => $this->responses->empty());

        $response = $this->router->handle($this->factory->createServerRequest('OPTIONS', 'http://localhost/status'));

        self::assertSame(204, $response->getStatusCode());
        self::assertSame('GET, HEAD, OPTIONS', $response->getHeaderLine('Allow'));
        self::assertSame('', (string) $response->getBody());
    }

    public function testPutPatchUnknownMethodsAndOptionsAsterisk(): void
    {
        $this->router->get('/resource', fn () => $this->responses->empty());
        $this->router->post('/resource', fn () => $this->responses->text('POST'));
        $this->router->put('/resource', fn () => $this->responses->text('PUT'));
        $this->router->patch('/resource', fn () => $this->responses->text('PATCH'));

        foreach (['PUT', 'PATCH'] as $method) {
            $response = $this->router->handle($this->factory->createServerRequest($method, 'http://localhost/resource'));
            self::assertSame($method, (string) $response->getBody());
        }
        self::assertSame(501, $this->router->handle($this->factory->createServerRequest('PROPFIND', 'http://localhost/resource'))->getStatusCode());
        $options = $this->factory->createServerRequest('OPTIONS', 'http://localhost/')->withRequestTarget('*');
        self::assertSame('GET, HEAD, OPTIONS, PATCH, POST, PUT', $this->router->handle($options)->getHeaderLine('Allow'));
    }

    public function testInvalidEncodedPathIsRejected(): void
    {
        $request = $this->factory->createServerRequest('GET', 'http://localhost/%2e%2e/secret');
        $invalidUtf8 = $this->factory->createServerRequest('GET', 'http://localhost/%FF');

        self::assertSame(400, $this->router->handle($request)->getStatusCode());
        self::assertSame(400, $this->router->handle($invalidUtf8)->getStatusCode());
    }

    public function testRepeatedTrailingAndInteriorSeparatorsAreRejected(): void
    {
        foreach (['/echo//', '/echo///', '/echo//tail'] as $path) {
            try {
                $this->router->get($path, fn () => $this->responses->empty());
                self::fail('A route with repeated separators was accepted: ' . $path);
            } catch (InvalidRouteException) {
                self::assertTrue(true);
            }
        }

        $this->router->get('/echo', fn () => $this->responses->text('ok'));
        foreach (['/echo//', '/echo///'] as $target) {
            self::assertSame(400, $this->router->handle($this->factory->createServerRequest('GET', 'http://localhost' . $target))->getStatusCode());
        }
        self::assertSame('ok', (string) $this->router->handle($this->factory->createServerRequest('GET', 'http://localhost/echo/'))->getBody());
    }

    public function testNamedUrlRejectsValuesThatWouldCreateAmbiguousOrInvalidPaths(): void
    {
        $this->router->get('/files/{name}', fn () => $this->responses->empty())->name('files.show');

        foreach (['bad' . chr(255), '%2f'] as $value) {
            try {
                $this->router->url('files.show', ['name' => $value]);
                self::fail('Invalid URL segment was accepted.');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testGroupsComposePrefixNamesAndMiddleware(): void
    {
        $this->router->group('/api', function ($api): void {
            $api->group('/v1', function ($version): void {
                $version->get('/ping', fn () => $this->responses->text('pong'))->name('ping');
            }, namePrefix: 'v1');
        }, namePrefix: 'api');

        self::assertSame('/api/v1/ping', $this->router->url('api.v1.ping'));
        self::assertSame('pong', (string) $this->router->handle($this->factory->createServerRequest('GET', 'http://localhost/api/v1/ping'))->getBody());
    }

    public function testGroupAndRouteMiddlewareWrapEndpointInDeclarationOrder(): void
    {
        $events = (object) ['values' => []];
        $middleware = static fn (string $name): MiddlewareInterface => new class($name, $events) implements MiddlewareInterface {
            public function __construct(private string $name, private object $events) {}
            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                $this->events->values[] = $this->name . ':before';
                $response = $handler->handle($request);
                $this->events->values[] = $this->name . ':after';
                return $response;
            }
        };
        $route = null;
        $responses = $this->responses;
        $this->router->group('/private', static function ($group) use (&$route, $responses): void {
            $route = $group->get('/ping', static fn () => $responses->text('ok'));
        }, [$middleware('group')]);
        $route->middleware($middleware('route'));

        $this->router->handle($this->factory->createServerRequest('GET', 'http://localhost/private/ping'));

        self::assertSame(['group:before', 'route:before', 'route:after', 'group:after'], $events->values);
    }
}
