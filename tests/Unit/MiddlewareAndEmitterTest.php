<?php

declare(strict_types=1);

namespace GouveaTech\Http\Tests\Unit;

use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Http\Emitter\SapiResponseEmitter;
use GouveaTech\Http\Middleware\ErrorHandlingMiddleware;
use GouveaTech\Http\Middleware\MiddlewareQueue;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;

final class MiddlewareAndEmitterTest extends TestCase
{
    public function testMiddlewareOrderIsNestedAndShortCircuitStopsDownstream(): void
    {
        $factory = new Psr17Factory();
        $responses = new ResponseFactory($factory, $factory);
        $events = (object) ['values' => []];
        $middleware = static fn (string $name): MiddlewareInterface => new class($name, $events, $responses) implements MiddlewareInterface {
            public function __construct(private string $name, private object $events, private ResponseFactory $responses) {}
            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                $this->events->values[] = $this->name . ':before';
                $response = $this->name === 'short' ? $this->responses->text('stopped') : $handler->handle($request);
                $this->events->values[] = $this->name . ':after';
                return $response;
            }
        };
        $queue = new MiddlewareQueue([$middleware('one'), $middleware('short'), $middleware('never')]);
        $terminal = new class($responses, $events) implements RequestHandlerInterface {
            public function __construct(private ResponseFactory $responses, private object $events) {}
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->events->values[] = 'terminal';
                return $this->responses->text('done');
            }
        };

        $response = $queue->handle($factory->createServerRequest('GET', '/'), $terminal);

        self::assertSame('stopped', (string) $response->getBody());
        self::assertSame(['one:before', 'short:before', 'short:after', 'one:after'], $events->values);
    }

    public function testProductionErrorHandlerHidesInternalMessage(): void
    {
        $factory = new Psr17Factory();
        $errors = new ErrorHandlingMiddleware(new ResponseFactory($factory, $factory));
        $handler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface { throw new RuntimeException('database password leaked'); }
        };

        $response = $errors->process($factory->createServerRequest('GET', '/'), $handler);

        self::assertSame(500, $response->getStatusCode());
        self::assertSame('Internal Server Error', (string) $response->getBody());
    }

    public function testEmitterWritesStatusHeadersAndBodyAndSuppressesHeadBody(): void
    {
        $factory = new Psr17Factory();
        $responses = new ResponseFactory($factory, $factory);
        $status = null;
        $headers = [];
        $body = '';
        $emitter = new \GouveaTech\Http\Emitter\SapiResponseEmitter(
            static function (int $value) use (&$status): void { $status = $value; },
            static function (string $line, bool $replace) use (&$headers): void { $headers[] = $line; },
            static function (string $chunk) use (&$body): void { $body .= $chunk; },
        );
        $response = $responses->text('hello', 201, ['X-Result' => 'ok']);

        $emitter->emit($response, 'HEAD');

        self::assertSame(201, $status);
        self::assertContains('X-Result: ok', $headers);
        self::assertSame('', $body);
    }

    public function testEmitterValidatesEveryHeaderBeforeWritingTheStatus(): void
    {
        $status = null;
        $writtenHeaders = [];
        $response = $this->createMock(\Psr\Http\Message\ResponseInterface::class);
        $response->method('getStatusCode')->willReturn(200);
        $response->method('getHeaders')->willReturn(['X-Safe' => ['ok'], 'X-Bad' => ["value\r\nInjected: yes"]]);
        $emitter = new SapiResponseEmitter(
            static function (int $value) use (&$status): void { $status = $value; },
            static function (string $line, bool $replace) use (&$writtenHeaders): void { $writtenHeaders[] = $line; },
            static function (string $chunk): void {},
        );

        try {
            $emitter->emit($response);
            self::fail('Invalid response header was accepted.');
        } catch (\InvalidArgumentException) {
            self::assertNull($status);
            self::assertSame([], $writtenHeaders);
        }
    }
}
