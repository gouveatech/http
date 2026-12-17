<?php

declare(strict_types=1);

namespace GouveaTech\Http\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SapiEmitterTest extends TestCase
{
    private static ?SapiTestServer $server = null;

    public static function setUpBeforeClass(): void
    {
        self::$server = new SapiTestServer();
    }

    public static function tearDownAfterClass(): void
    {
        self::$server?->close();
        self::$server = null;
    }

    /** @return iterable<string, array{int}> */
    public static function locationStatuses(): iterable
    {
        foreach ([200, 201, 202, 302, 303, 307, 308] as $status) {
            yield 'Location with ' . $status => [$status];
        }
    }

    /** @return iterable<string, array{int}> */
    public static function authenticationStatuses(): iterable
    {
        foreach ([200, 401, 403] as $status) {
            yield 'WWW-Authenticate with ' . $status => [$status];
        }
    }

    /** @return iterable<string, array{int}> */
    public static function emptyStatuses(): iterable
    {
        foreach ([200, 201, 202, 401] as $status) {
            yield 'empty ' . $status => [$status];
        }
    }

    /** @return iterable<string, array{int}> */
    public static function bodySizes(): iterable
    {
        foreach ([8191, 8192, 8193, 16384, 204800] as $size) {
            yield $size . ' bytes' => [$size];
        }
    }

    /** @return iterable<string, array{string}> */
    public static function numericHeaderNames(): iterable
    {
        foreach (['123', '0', '-1'] as $name) {
            yield $name => [$name];
        }
    }

    #[DataProvider('locationStatuses')]
    public function testActualSapiKeepsStatusesWithLocationWithoutFollowingRedirects(int $status): void
    {
        $response = self::server()->request('/?case=location-' . $status);

        self::assertSame($status, $response['status']);
        self::assertCompleted($response);
        self::assertSame('/target', $response['headers']['location'][0] ?? null);
        self::assertSame('location-body', $response['body']);
        self::assertSame(strlen($response['body']), (int) ($response['headers']['content-length'][0] ?? strlen($response['body'])));
    }

    #[DataProvider('authenticationStatuses')]
    public function testActualSapiKeepsStatusesWithWwwAuthenticate(int $status): void
    {
        $response = self::server()->request('/?case=authenticate-' . $status);

        self::assertSame($status, $response['status']);
        self::assertCompleted($response);
        self::assertSame('Bearer realm="test"', $response['headers']['www-authenticate'][0] ?? null);
        self::assertSame('auth-body', $response['body']);
    }

    #[DataProvider('emptyStatuses')]
    public function testActualSapiEmitsEmptyBodies(int $status): void
    {
        $response = self::server()->request('/?case=empty-' . $status);

        self::assertSame($status, $response['status']);
        self::assertCompleted($response);
        self::assertSame('', $response['body']);
    }

    public function testActualSapiEmitsAnEmptyRedirectWithoutFollowingIt(): void
    {
        $response = self::server()->request('/?case=empty-redirect');

        self::assertSame(302, $response['status']);
        self::assertCompleted($response);
        self::assertSame('/target', $response['headers']['location'][0] ?? null);
        self::assertSame('', $response['body']);
    }

    #[DataProvider('bodySizes')]
    public function testActualSapiEmitsExactBodyBytes(int $size): void
    {
        $response = self::server()->request('/?case=body-' . $size);

        self::assertSame(200, $response['status']);
        self::assertCompleted($response);
        self::assertSame((string) $size, $response['headers']['content-length'][0] ?? null);
        self::assertSame($size, strlen($response['body']));
        self::assertSame(str_repeat('a', $size), $response['body']);
    }

    public function testActualSapiEmitsBodiesWrittenOrPreviouslyConsumed(): void
    {
        foreach (['write-body' => 'written-body', 'stringified-body' => 'cursor-body', 'middle-cursor' => 'cursor-body', 'end-cursor' => 'cursor-body'] as $case => $expected) {
            $response = self::server()->request('/?case=' . $case);

            self::assertSame(200, $response['status'], $case);
            self::assertCompleted($response);
            self::assertSame($expected, $response['body'], $case);
        }
    }

    #[DataProvider('numericHeaderNames')]
    public function testActualSapiRejectsNumericHeaderNamesAsBadRequests(string $name): void
    {
        $response = self::server()->requestWithRawHeader('/?case=sapi-request', $name);

        self::assertSame(400, $response['status'], 'Header name: ' . $name);
        self::assertSame('Bad Request', $response['body'], 'Header name: ' . $name);
    }

    private static function server(): SapiTestServer
    {
        if (self::$server === null) {
            throw new \LogicException('The SAPI test server has not been started.');
        }

        return self::$server;
    }

    /** @param array{status: int, headers: array<string, list<string>>, body: string} $response */
    private static function assertCompleted(array $response): void
    {
        self::assertSame('yes', $response['headers']['x-test-emitter-complete'][0] ?? null);
    }
}
