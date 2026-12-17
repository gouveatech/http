<?php

declare(strict_types=1);

namespace GouveaTech\Http\Emitter;

use Closure;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/** Streams a PSR-7 response through the active PHP SAPI without buffering the body. */
final class SapiResponseEmitter
{
    private Closure $sendStatus;
    private Closure $sendHeader;
    private Closure $write;
    private bool $usesNativeSapi;

    /** Optional writers make status/header/body behavior testable without a web server. */
    public function __construct(?callable $sendStatus = null, ?callable $sendHeader = null, ?callable $write = null)
    {
        $this->usesNativeSapi = $sendStatus === null && $sendHeader === null && $write === null;
        $this->sendStatus = Closure::fromCallable($sendStatus ?? static function (int $status): void {
            http_response_code($status);
        });
        $this->sendHeader = Closure::fromCallable($sendHeader ?? static function (string $line, bool $replace): void {
            header($line, $replace);
        });
        $this->write = Closure::fromCallable($write ?? static function (string $chunk): void {
            echo $chunk;
        });
    }

    public function emit(ResponseInterface $response, string $requestMethod = 'GET'): void
    {
        if ($this->usesNativeSapi && headers_sent($file, $line)) {
            throw new RuntimeException(sprintf('HTTP headers were already sent at %s:%d.', $file, $line));
        }
        $status = $response->getStatusCode();
        if ($status < 100 || $status > 599) {
            throw new InvalidArgumentException('HTTP response status must be between 100 and 599.');
        }

        $headers = [];
        foreach ($response->getHeaders() as $name => $values) {
            // PHP casts numeric-string array keys to integers, but the HTTP token is still textual.
            $name = (string) $name;
            if (preg_match("/^[!#$%&'*+.^_`|~0-9A-Za-z-]+$/D", $name) !== 1) {
                throw new InvalidArgumentException('HTTP response header name is invalid.');
            }
            foreach ($values as $value) {
                if (preg_match('/[\x00-\x08\x0a-\x1f\x7f]/', $value) === 1) {
                    throw new InvalidArgumentException('HTTP response header value contains a control character.');
                }
                if ($this->bodyMustBeEmpty($status) && in_array(strtolower($name), ['content-length', 'transfer-encoding'], true)) {
                    continue;
                }
                $headers[] = $name . ': ' . $value;
            }
        }

        foreach ($headers as $header) {
            ($this->sendHeader)($header, false);
        }
        // Location and WWW-Authenticate can make PHP choose an implicit status. Set the
        // response status after headers so the PSR-7 status remains authoritative.
        ($this->sendStatus)($status);

        if ($requestMethod === 'HEAD' || $this->bodyMustBeEmpty($status)) {
            return;
        }

        $body = $response->getBody();
        if ($body->isSeekable()) {
            $body->rewind();
        }
        while (!$body->eof()) {
            $chunk = $body->read(8192);
            if ($chunk === '') {
                if ($this->bodyReachedEof($body)) {
                    break;
                }
                throw new RuntimeException('The response body stream stopped before reaching EOF.');
            }
            ($this->write)($chunk);
        }
    }

    private function bodyMustBeEmpty(int $status): bool
    {
        return ($status >= 100 && $status < 200) || in_array($status, [204, 205, 304], true);
    }

    private function bodyReachedEof(StreamInterface $body): bool
    {
        return $body->eof();
    }
}
