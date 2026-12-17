<?php

declare(strict_types=1);

namespace GouveaTech\Http\Tests\Unit;

use GouveaTech\Http\Exception\BadRequestException;
use GouveaTech\Http\Exception\PayloadTooLargeException;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Http\Factory\SapiRequestFactory;
use InvalidArgumentException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7Server\ServerRequestCreator;
use PHPUnit\Framework\TestCase;

final class ResponseAndSapiTest extends TestCase
{
    private Psr17Factory $factory;
    private ResponseFactory $responses;
    private SapiRequestFactory $requests;

    protected function setUp(): void
    {
        $this->factory = new Psr17Factory();
        $this->responses = new ResponseFactory($this->factory, $this->factory);
        $this->requests = new SapiRequestFactory(new ServerRequestCreator($this->factory, $this->factory, $this->factory, $this->factory));
    }

    public function testJsonAndTextResponsesSetExpectedHeaders(): void
    {
        $json = $this->responses->json(['ok' => true]);
        $text = $this->responses->text('hello');

        self::assertSame('application/json; charset=utf-8', $json->getHeaderLine('Content-Type'));
        self::assertSame('{"ok":true}', (string) $json->getBody());
        self::assertSame('text/plain; charset=utf-8', $text->getHeaderLine('Content-Type'));
        self::assertSame('5', $text->getHeaderLine('Content-Length'));
    }

    public function testDownloadResponseUsesSafeFilenameAndStream(): void
    {
        $response = $this->responses->download($this->factory->createStream('report'), '../monthly report.csv', 'text/csv');

        self::assertSame('attachment; filename="monthly_report.csv"; filename*=UTF-8\'\'monthly%20report.csv', $response->getHeaderLine('Content-Disposition'));
        self::assertSame('6', $response->getHeaderLine('Content-Length'));
        self::assertSame('report', (string) $response->getBody());
    }

    public function testRedirectRejectsExternalAndMalformedLocations(): void
    {
        self::assertSame('/welcome', $this->responses->redirect('/welcome')->getHeaderLine('Location'));

        foreach ([
            '//outside.example',
            'https://outside.example',
            "/ok\r\nX-Evil: yes",
            "/ok\0bad",
            '/bad%zz',
            '/bad?query=%zz',
            '/bad#fragment=%zz',
            '/bad#first#second',
            '/bad#encoded%0Acontrol',
            '/a/../b',
            '/a//b',
            '/%2f%2fevil',
            '/%252f%252fevil',
            "/back\\slash",
        ] as $location) {
            try {
                $this->responses->redirect($location);
                self::fail('Unsafe redirect was accepted: ' . $location);
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testRedirectAcceptsSafeLocalFragments(): void
    {
        foreach (['/docs#secao', '/docs?lang=pt#introducao', '/account#profile'] as $location) {
            self::assertSame($location, $this->responses->redirect($location)->getHeaderLine('Location'));
        }
    }

    public function testRedirectAcceptsRouterGeneratedQueryWithEncodedSlashAndQueryControls(): void
    {
        $router = new \GouveaTech\Http\Routing\Router(
            $this->responses,
            new \GouveaTech\Http\Routing\ControllerResolver(new \GouveaTech\Core\Container\Container()),
        );
        $router->get('/login', fn () => $this->responses->empty())->name('login');
        $url = $router->url('login', [], ['next' => '/account']);

        self::assertSame('/login?next=%2Faccount', $url);
        self::assertSame($url, $this->responses->redirect($url)->getHeaderLine('Location'));
        self::assertSame('/login?note=%0A', $this->responses->redirect('/login?note=%0A')->getHeaderLine('Location'));
    }

    public function testSapiRequestParsesJsonAndDropsForwardedMetadata(): void
    {
        $request = $this->requests->fromArrays(
            ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/api/items', 'HTTP_HOST' => 'attacker.example', 'HTTP_X_FORWARDED_PROTO' => 'https'],
            ['Content-Type' => 'application/json', 'Host' => 'attacker.example', 'X-Forwarded-Host' => 'evil.example'],
            body: '{"name":"sample"}',
        );

        self::assertSame(['name' => 'sample'], $request->getParsedBody());
        self::assertFalse($request->hasHeader('X-Forwarded-Host'));
        self::assertSame('attacker.example', $request->getHeaderLine('Host'));
        self::assertSame('', $request->getUri()->getHost());
        self::assertSame('', $request->getUri()->getScheme());
        self::assertSame('/api/items', (string) $request->getUri());
    }

    public function testEmptyJsonBodyIsAbsent(): void
    {
        $empty = $this->requests->fromArrays(
            ['REQUEST_METHOD' => 'DELETE', 'REQUEST_URI' => '/api/items'],
            ['Content-Type' => 'application/json'],
            body: '',
        );
        self::assertNull($empty->getParsedBody());
    }

    public function testSapiRejectsCanonicalNumericHeaderNames(): void
    {
        foreach ([123, 0, -1] as $name) {
            try {
                $this->requests->fromArrays(
                    ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/'],
                    [$name => 'invalid-field'],
                );
                self::fail('Numeric request header name was accepted: ' . $name);
            } catch (BadRequestException) {
                self::assertTrue(true);
            }
        }
    }

    public function testSapiRejectsInvalidJsonAndPathTraversal(): void
    {
        try {
            $this->requests->fromArrays(['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/items'], ['Content-Type' => 'application/json'], body: '{');
            self::fail('Invalid JSON was accepted.');
        } catch (BadRequestException) {
            self::assertTrue(true);
        }

        $this->expectException(BadRequestException::class);
        $this->requests->fromArrays(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/%2e%2e/private']);
    }

    public function testSapiEnforcesBodyAndHeaderLimits(): void
    {
        $small = new SapiRequestFactory(new ServerRequestCreator($this->factory, $this->factory, $this->factory, $this->factory), 4, 1024, 2);

        try {
            $small->fromArrays(['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/'], ['Content-Length' => '5'], body: '12345');
            self::fail('Oversized body was accepted.');
        } catch (PayloadTooLargeException) {
            self::assertTrue(true);
        }

        $this->expectException(PayloadTooLargeException::class);
        $this->requests->fromArrays(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/'], ['X-Large' => str_repeat('x', 16_385)]);
    }

    public function testMethodOverrideHeaderDoesNotChangeSapiMethod(): void
    {
        $request = $this->requests->fromArrays(
            ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/items'],
            ['X-HTTP-Method-Override' => 'DELETE'],
        );

        self::assertSame('POST', $request->getMethod());
    }

    public function testSapiRejectsScalarJsonAndMalformedUploads(): void
    {
        try {
            $this->requests->fromArrays(['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/'], ['Content-Type' => 'application/json'], body: 'true');
            self::fail('Scalar JSON was accepted as a parsed request body.');
        } catch (BadRequestException) {
            self::assertTrue(true);
        }

        $this->expectException(BadRequestException::class);
        $this->requests->fromArrays(['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/'], files: ['upload' => 'not-an-upload-spec']);
    }

    public function testSapiRejectsControlCharactersInRequestHeaders(): void
    {
        $this->expectException(BadRequestException::class);
        $this->requests->fromArrays(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/'], ['X-Test' => "safe\r\nInjected: yes"]);
    }
}
