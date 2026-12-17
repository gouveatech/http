<?php

declare(strict_types=1);

namespace GouveaTech\Http\Factory;

use GouveaTech\Http\Exception\BadRequestException;
use GouveaTech\Http\Support\RoutePath;
use InvalidArgumentException;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use Throwable;

/** Helpers for common responses while keeping the public contract PSR-7. */
final class ResponseFactory
{
    public function __construct(
        private readonly ResponseFactoryInterface $responses,
        private readonly StreamFactoryInterface $streams,
    ) {
    }

    /** @param array<array-key, mixed> $headers */
    public function html(string $body, int $status = 200, array $headers = []): ResponseInterface
    {
        return $this->withStringBody($body, 'text/html; charset=utf-8', $status, $headers);
    }

    /** @param array<array-key, mixed> $headers */
    public function text(string $body, int $status = 200, array $headers = []): ResponseInterface
    {
        return $this->withStringBody($body, 'text/plain; charset=utf-8', $status, $headers);
    }

    /** @param array<array-key, mixed> $headers */
    public function json(mixed $data, int $status = 200, array $headers = []): ResponseInterface
    {
        $body = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return $this->withStringBody($body, 'application/json; charset=utf-8', $status, $headers);
    }

    /** @param array<array-key, mixed> $headers */
    public function empty(int $status = 204, array $headers = []): ResponseInterface
    {
        return $this->withHeaders($this->responses->createResponse($status), $headers);
    }

    public function withoutBody(ResponseInterface $response): ResponseInterface
    {
        $size = $response->getBody()->getSize();
        if ($size !== null && !$response->hasHeader('Content-Length')) {
            $response = $response->withHeader('Content-Length', (string) $size);
        }

        return $response->withBody($this->streams->createStream(''));
    }

    /** @param array<array-key, mixed> $headers */
    public function stream(
        StreamInterface $body,
        int $status = 200,
        string $contentType = 'application/octet-stream',
        array $headers = [],
    ): ResponseInterface {
        if (!$this->validMediaType($contentType)) {
            throw new InvalidArgumentException('The media type is invalid.');
        }

        $response = $this->responses->createResponse($status)
            ->withHeader('Content-Type', $contentType)
            ->withBody($body);
        if ($body->getSize() !== null && !$response->hasHeader('Content-Length')) {
            $response = $response->withHeader('Content-Length', (string) $body->getSize());
        }

        return $this->withHeaders($response, $headers);
    }

    /** @param array<array-key, mixed> $headers */
    public function redirect(string $location, int $status = 302, array $headers = []): ResponseInterface
    {
        if (!in_array($status, [301, 302, 303, 307, 308], true)) {
            throw new InvalidArgumentException('Redirect status must be 301, 302, 303, 307, or 308.');
        }
        if (strlen($location) > 2048
            || preg_match('/[\x00-\x20\x7f\\\\]/', $location) === 1
            || !str_starts_with($location, '/')
            || str_starts_with($location, '//')
        ) {
            throw new InvalidArgumentException('Redirect location must be a safe origin-relative URL.');
        }

        $fragmentPosition = strpos($location, '#');
        $beforeFragment = $fragmentPosition === false ? $location : substr($location, 0, $fragmentPosition);
        $fragment = $fragmentPosition === false ? null : substr($location, $fragmentPosition + 1);
        if ($fragment !== null && (str_contains($fragment, '#')
            || !$this->hasValidPercentEncoding($fragment)
            || preg_match('/%(?:0[0-9a-f]|1[0-9a-f]|7f)/i', $fragment) === 1
        )) {
            throw new InvalidArgumentException('Redirect fragment contains an invalid or unsafe escape.');
        }

        $queryPosition = strpos($beforeFragment, '?');
        $path = $queryPosition === false ? $beforeFragment : substr($beforeFragment, 0, $queryPosition);
        $query = $queryPosition === false ? null : substr($beforeFragment, $queryPosition + 1);
        if ($query !== null && !$this->hasValidPercentEncoding($query)) {
            throw new InvalidArgumentException('Redirect query contains an invalid percent escape.');
        }

        try {
            RoutePath::requestTarget($path);
        } catch (BadRequestException $failure) {
            throw new InvalidArgumentException('Redirect path must be a safe origin-relative path.', 0, $failure);
        }

        $response = $this->responses->createResponse($status)->withHeader('Location', $location);

        return $this->withHeaders($response, $headers);
    }

    /** @param array<array-key, mixed> $headers */
    public function download(
        StreamInterface|string $source,
        string $filename,
        string $mediaType = 'application/octet-stream',
        int $status = 200,
        array $headers = [],
    ): ResponseInterface {
        if (preg_match('/[\x00-\x1f\x7f]/', $filename) === 1) {
            throw new InvalidArgumentException('Download filename contains control characters.');
        }
        $filename = basename(str_replace('\\', '/', trim($filename)));
        if ($filename === '' || $filename === '.' || $filename === '..') {
            throw new InvalidArgumentException('Download filename is empty or invalid.');
        }
        if (!$this->validMediaType($mediaType)) {
            throw new InvalidArgumentException('The media type is invalid.');
        }

        try {
            $stream = is_string($source) ? $this->streams->createStreamFromFile($source) : $source;
        } catch (Throwable $failure) {
            throw new InvalidArgumentException('The download source could not be opened.', 0, $failure);
        }

        $fallback = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) ?: 'download';
        $disposition = 'attachment; filename="' . $fallback . '"; filename*=UTF-8\'\'' . rawurlencode($filename);

        return $this->stream($stream, $status, $mediaType, [
            'Content-Disposition' => $disposition,
            ...$headers,
        ]);
    }

    /** @param array<string, string|list<string>> $headers */
    private function withStringBody(string $body, string $contentType, int $status, array $headers): ResponseInterface
    {
        $stream = $this->streams->createStream($body);
        $response = $this->responses->createResponse($status)
            ->withHeader('Content-Type', $contentType)
            ->withHeader('Content-Length', (string) strlen($body))
            ->withBody($stream);

        return $this->withHeaders($response, $headers);
    }

    /** @param array<array-key, mixed> $headers */
    private function withHeaders(ResponseInterface $response, array $headers): ResponseInterface
    {
        foreach ($headers as $name => $value) {
            if (!is_string($name)) {
                throw new InvalidArgumentException('Response header names must be strings.');
            }
            if (is_string($value)) {
                $response = $response->withHeader($name, $value);
                continue;
            }
            if (!is_array($value)) {
                throw new InvalidArgumentException('Response header values must be strings or string lists.');
            }
            $values = [];
            foreach ($value as $headerValue) {
                if (!is_string($headerValue)) {
                    throw new InvalidArgumentException('Response header lists may contain only strings.');
                }
                $values[] = $headerValue;
            }
            $response = $response->withHeader($name, $values);
        }

        return $response;
    }

    private function validMediaType(string $mediaType): bool
    {
        return preg_match("~^[!#$%&'*+.^_`|a-zA-Z0-9-]+/[!#$%&'*+.^_`|a-zA-Z0-9-]+$~D", $mediaType) === 1;
    }

    private function hasValidPercentEncoding(string $value): bool
    {
        return preg_match('/%(?![a-f0-9]{2})/i', $value) !== 1;
    }
}
