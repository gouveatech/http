<?php

declare(strict_types=1);

namespace GouveaTech\Http\Tests\Unit;

use GouveaTech\Http\Emitter\SapiResponseEmitter;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

final class EmitterRegressionTest extends TestCase
{
    private Psr17Factory $factory;

    protected function setUp(): void
    {
        $this->factory = new Psr17Factory();
    }

    public function testEmptyBodyDoesNotLookLikeAnInterruptedStream(): void
    {
        self::assertSame('', $this->emitted(new Response(302, ['Location' => '/account'])));
    }

    public function testBodyWrittenThroughPsr7StreamIsEmitted(): void
    {
        $response = $this->factory->createResponse(200);
        $response->getBody()->write('hello');

        self::assertSame('hello', $this->emitted($response));
    }

    public function testBodyReadOrStringifiedBeforeEmissionIsRewound(): void
    {
        $readResponse = new Response(200, [], 'read-body');
        $readResponse->getBody()->read(4);
        $stringifiedResponse = new Response(200, [], 'string-body');
        (string) $stringifiedResponse->getBody();

        self::assertSame('read-body', $this->emitted($readResponse));
        self::assertSame('string-body', $this->emitted($stringifiedResponse));
    }

    public function testBodyWithCursorInMiddleOrAtEndIsRewound(): void
    {
        foreach ([2, strlen('complete-body')] as $offset) {
            $response = new Response(200, [], 'complete-body');
            $response->getBody()->seek($offset);

            self::assertSame('complete-body', $this->emitted($response));
        }
    }

    public function testNonSeekableBodyIsEmittedFromItsCurrentPosition(): void
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('isSeekable')->willReturn(false);
        $stream->expects(self::never())->method('rewind');
        $stream->method('eof')->willReturnOnConsecutiveCalls(false, true);
        $stream->method('read')->with(8192)->willReturn('remaining');

        self::assertSame('remaining', $this->emitted($this->responseWithBody($stream)));
    }

    public function testEmptyReadAtEofCompletesAndEmptyReadBeforeEofThrows(): void
    {
        $finished = $this->createMock(StreamInterface::class);
        $finished->method('isSeekable')->willReturn(false);
        $finished->method('eof')->willReturnOnConsecutiveCalls(false, true);
        $finished->method('read')->with(8192)->willReturn('');
        self::assertSame('', $this->emitted($this->responseWithBody($finished)));

        $stalled = $this->createMock(StreamInterface::class);
        $stalled->method('isSeekable')->willReturn(false);
        $stalled->method('eof')->willReturn(false);
        $stalled->method('read')->with(8192)->willReturn('');
        $this->expectException(RuntimeException::class);
        $this->emit($this->responseWithBody($stalled), static function (string $chunk): void {});
    }

    public function testInterruptedStreamThrowsAfterPreservingOnlyAlreadyWrittenBytes(): void
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('isSeekable')->willReturn(false);
        $stream->method('eof')->willReturnOnConsecutiveCalls(false, false, false);
        $stream->method('read')->with(8192)->willReturnOnConsecutiveCalls('partial', '');
        $output = '';

        try {
            $this->emit($this->responseWithBody($stream), static function (string $chunk) use (&$output): void {
                $output .= $chunk;
            });
            self::fail('A stream interrupted before EOF was accepted.');
        } catch (RuntimeException) {
            self::assertSame('partial', $output);
        }
    }

    public function testNumericResponseHeaderKeyIsHandledWithoutTypeErrorAndStatusIsLast(): void
    {
        $response = $this->createMock(ResponseInterface::class);
        $response->method('getStatusCode')->willReturn(201);
        $response->method('getHeaders')->willReturn([123 => ['numeric-field']]);
        $response->method('getBody')->willReturn($this->factory->createStream(''));
        $events = [];
        $this->emit(
            $response,
            static function (string $chunk): void {},
            static function (string $line, bool $replace) use (&$events): void { $events[] = 'header:' . $line; },
            static function (int $status) use (&$events): void { $events[] = 'status:' . $status; },
        );

        self::assertSame(['header:123: numeric-field', 'status:201'], $events);
    }

    private function emitted(ResponseInterface $response): string
    {
        $output = '';
        $this->emit($response, static function (string $chunk) use (&$output): void { $output .= $chunk; });

        return $output;
    }

    private function emit(
        ResponseInterface $response,
        callable $write,
        ?callable $sendHeader = null,
        ?callable $sendStatus = null,
    ): void {
        (new SapiResponseEmitter(
            $sendStatus ?? static function (int $status): void {},
            $sendHeader ?? static function (string $line, bool $replace): void {},
            $write,
        ))->emit($response);
    }

    private function responseWithBody(StreamInterface $body): ResponseInterface
    {
        $response = $this->createMock(ResponseInterface::class);
        $response->method('getStatusCode')->willReturn(200);
        $response->method('getHeaders')->willReturn([]);
        $response->method('getBody')->willReturn($body);

        return $response;
    }
}
