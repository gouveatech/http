<?php

declare(strict_types=1);

namespace GouveaTech\Http\Factory;

use GouveaTech\Http\Exception\BadRequestException;
use GouveaTech\Http\Exception\PayloadTooLargeException;
use GouveaTech\Http\Support\RoutePath;
use JsonException;
use Nyholm\Psr7Server\ServerRequestCreator;
use Nyholm\Psr7Server\ServerRequestCreatorInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/** Creates bounded PSR-7 requests from PHP SAPI input without trusting proxy metadata. */
final class SapiRequestFactory
{
    public function __construct(
        private readonly ServerRequestCreatorInterface $creator,
        private readonly int $maxBodyBytes = 2_097_152,
        private readonly int $maxHeaderBytes = 16_384,
        private readonly int $maxFiles = 20,
    ) {
        if ($maxBodyBytes < 1 || $maxHeaderBytes < 1024 || $maxFiles < 0) {
            throw new \InvalidArgumentException('SAPI request limits must be positive and reasonable.');
        }
    }

    public function fromGlobals(): ServerRequestInterface
    {
        $server = $_SERVER;
        if (function_exists('getallheaders')) {
            $headers = getallheaders() ?: ServerRequestCreator::getHeadersFromServer($server);
        } else {
            $headers = ServerRequestCreator::getHeadersFromServer($server);
        }
        $body = $this->readInput();

        return $this->fromArrays(
            $server,
            $headers,
            $_COOKIE,
            $_GET,
            $_POST,
            $_FILES,
            $body,
            true,
        );
    }

    /**
     * Create a request from trusted SAPI-shaped values. This adapter is useful for server integrations and tests;
     * its arrays must not be populated directly from an untrusted payload.
     *
     * @param array<string, mixed> $server
     * @param array<string|int, mixed> $headers
     * @param array<string, mixed> $cookies
     * @param array<string, mixed> $query
     * @param array<string, mixed>|null $formBody
     * @param array<string, mixed> $files
     */
    public function fromArrays(
        array $server,
        array $headers = [],
        array $cookies = [],
        array $query = [],
        ?array $formBody = null,
        array $files = [],
        string $body = '',
        bool $requireUploadedFiles = false,
    ): ServerRequestInterface {
        $method = $server['REQUEST_METHOD'] ?? 'GET';
        if (!is_string($method) || strlen($method) > 32
            || preg_match("/^[!#$%&'*+.^_`|~0-9A-Za-z-]+$/D", $method) !== 1
        ) {
            throw new BadRequestException();
        }

        $target = $server['REQUEST_URI'] ?? '/';
        if (!is_string($target)) {
            throw new BadRequestException();
        }
        RoutePath::requestTarget($target);
        if ($target === '*' && $method !== 'OPTIONS') {
            throw new BadRequestException();
        }
        if (strlen($body) > $this->maxBodyBytes) {
            throw new PayloadTooLargeException();
        }

        $safeHeaders = $this->normalizeHeaders($headers);
        $contentLength = $this->contentLength($safeHeaders, $server);
        if ($contentLength !== null && $contentLength > $this->maxBodyBytes) {
            throw new PayloadTooLargeException();
        }
        $this->validateTree($query, 16, 1000);
        $this->validateTree($cookies, 8, 500);
        $this->validateTree($formBody ?? [], 16, 1000);
        $this->validateFiles($files, $requireUploadedFiles);

        $safeServer = $this->safeServer($server, $method, $target);
        $contentType = $this->contentType($safeHeaders);
        $parsedBody = null;
        if (str_contains($contentType, 'application/x-www-form-urlencoded') || str_contains($contentType, 'multipart/form-data')) {
            if ($method === 'POST') {
                $parsedBody = $formBody;
            }
        }

        try {
            $request = $this->creator->fromArrays(
                $safeServer,
                $safeHeaders,
                $cookies,
                $query,
                $parsedBody,
                $files,
                $body,
            );
        } catch (Throwable $failure) {
            throw new BadRequestException('Bad Request');
        }

        if ($this->isJson($contentType) && $body !== '') {
            try {
                $decoded = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
            } catch (JsonException $failure) {
                throw new BadRequestException('Invalid JSON request body');
            }
            if (!is_array($decoded)) {
                throw new BadRequestException('JSON request body must be an object or array');
            }
            $request = $request->withParsedBody($decoded);
        }

        // The PSR-7 server creator infers an HTTP scheme even without a trusted authority,
        // producing values such as "http:/path". Keep the SAPI request URI origin-form;
        // Host remains available only as an untrusted request header.
        $request = $request->withUri(
            $request->getUri()->withScheme('')->withUserInfo('')->withHost('')->withPort(null),
            true,
        );

        return $request;
    }

    private function readInput(): string
    {
        $stream = @fopen('php://input', 'rb');
        if ($stream === false) {
            return '';
        }
        try {
            $body = stream_get_contents($stream, $this->maxBodyBytes + 1);
        } finally {
            fclose($stream);
        }
        if ($body === false) {
            throw new BadRequestException();
        }
        if (strlen($body) > $this->maxBodyBytes) {
            throw new PayloadTooLargeException();
        }

        return $body;
    }

    /**
     * @param array<string|int, mixed> $headers
     * @return array<string, string|list<string>>
     */
    private function normalizeHeaders(array $headers): array
    {
        $safe = [];
        $total = 0;
        foreach ($headers as $name => $value) {
            if (!is_string($name) || $name === (string) (int) $name) {
                throw new BadRequestException();
            }
            if (preg_match("/^[!#$%&'*+.^_`|~0-9A-Za-z-]+$/D", $name) !== 1) {
                throw new BadRequestException();
            }
            $lowerName = strtolower($name);
            if ($lowerName === 'forwarded' || str_starts_with($lowerName, 'x-forwarded-')) {
                continue;
            }
            $values = is_array($value) ? array_values($value) : [$value];
            if ($values === []) {
                throw new BadRequestException();
            }
            $normalizedValues = [];
            foreach ($values as $headerValue) {
                if (!is_string($headerValue) && !is_numeric($headerValue)) {
                    throw new BadRequestException();
                }
                $headerValue = (string) $headerValue;
                if (preg_match('/[\x00-\x08\x0a-\x1f\x7f]/', $headerValue) === 1) {
                    throw new BadRequestException();
                }
                $total += strlen($name) + strlen($headerValue);
                if ($total > $this->maxHeaderBytes) {
                    throw new PayloadTooLargeException();
                }
                $normalizedValues[] = $headerValue;
            }
            $safe[$name] = count($normalizedValues) === 1 ? $normalizedValues[0] : $normalizedValues;
        }

        return $safe;
    }

    /**
     * @param array<string, string|list<string>> $headers
     * @param array<string, mixed> $server
     */
    private function contentLength(array $headers, array $server): ?int
    {
        $values = [];
        foreach ($headers as $name => $value) {
            if (strtolower($name) === 'content-length') {
                $values = is_array($value) ? $value : [$value];
                break;
            }
        }
        if ($values === [] && isset($server['CONTENT_LENGTH'])) {
            $values = [(string) $server['CONTENT_LENGTH']];
        }
        if ($values === []) {
            return null;
        }
        if (count($values) !== 1 || preg_match('/^[0-9]{1,10}$/D', $values[0]) !== 1) {
            throw new BadRequestException();
        }

        return (int) $values[0];
    }

    /**
     * @param array<string, mixed> $server
     * @return array<string, mixed>
     */
    private function safeServer(array $server, string $method, string $target): array
    {
        $protocol = $server['SERVER_PROTOCOL'] ?? 'HTTP/1.1';
        if (!is_string($protocol) || !in_array($protocol, ['HTTP/1.0', 'HTTP/1.1', 'HTTP/2', 'HTTP/3'], true)) {
            $protocol = 'HTTP/1.1';
        }
        $query = parse_url($target, PHP_URL_QUERY);
        $safe = [
            'REQUEST_METHOD' => $method,
            'REQUEST_URI' => $target,
            'QUERY_STRING' => is_string($query) ? $query : '',
            'SERVER_PROTOCOL' => $protocol,
        ];
        if (($server['HTTPS'] ?? null) === 'on' || ($server['HTTPS'] ?? null) === '1') {
            $safe['HTTPS'] = 'on';
        }
        if (isset($server['REMOTE_ADDR']) && is_string($server['REMOTE_ADDR']) && filter_var($server['REMOTE_ADDR'], FILTER_VALIDATE_IP) !== false) {
            $safe['REMOTE_ADDR'] = $server['REMOTE_ADDR'];
        }
        foreach (['REQUEST_TIME', 'REQUEST_TIME_FLOAT'] as $key) {
            if (isset($server[$key]) && (is_int($server[$key]) || is_float($server[$key]))) {
                $safe[$key] = $server[$key];
            }
        }

        return $safe;
    }

    /** @param array<string, string|list<string>> $headers */
    private function contentType(array $headers): string
    {
        foreach ($headers as $name => $value) {
            if (strtolower($name) !== 'content-type') {
                continue;
            }
            if (!is_string($value)) {
                throw new BadRequestException();
            }

            return strtolower(trim(explode(';', $value, 2)[0]));
        }

        return '';
    }

    private function isJson(string $contentType): bool
    {
        return $contentType === 'application/json'
            || (str_starts_with($contentType, 'application/') && str_ends_with($contentType, '+json'));
    }

    /** @param array<string, mixed> $tree */
    private function validateTree(array $tree, int $maxDepth, int $maxNodes): void
    {
        $nodes = 0;
        $visit = function (mixed $value, int $depth) use (&$visit, &$nodes, $maxDepth, $maxNodes): void {
            if (++$nodes > $maxNodes || $depth > $maxDepth) {
                throw new PayloadTooLargeException();
            }
            if (!is_array($value)) {
                if (!is_scalar($value) && $value !== null) {
                    throw new BadRequestException();
                }
                return;
            }
            foreach ($value as $child) {
                $visit($child, $depth + 1);
            }
        };
        $visit($tree, 0);
    }

    /** @param array<string, mixed> $files */
    private function validateFiles(array $files, bool $requireUploadedFiles): void
    {
        $count = 0;
        $visit = function (mixed $node, int $depth) use (&$visit, &$count, $requireUploadedFiles): void {
            if (!is_array($node) || $depth > 8) {
                throw new BadRequestException('Malformed uploaded file data');
            }
            if (array_key_exists('tmp_name', $node) || array_key_exists('error', $node)) {
                foreach (['tmp_name', 'size', 'error', 'name', 'type'] as $key) {
                    if (!array_key_exists($key, $node)) {
                        throw new BadRequestException('Malformed uploaded file data');
                    }
                }
                if (is_array($node['tmp_name'])) {
                    foreach (['size', 'error', 'name', 'type'] as $key) {
                        if (!is_array($node[$key]) || array_keys($node[$key]) !== array_keys($node['tmp_name'])) {
                            throw new BadRequestException('Malformed uploaded file data');
                        }
                    }
                    foreach ($node['tmp_name'] as $key => $tmpName) {
                        $visit([
                            'tmp_name' => $tmpName,
                            'size' => $node['size'][$key],
                            'error' => $node['error'][$key],
                            'name' => $node['name'][$key],
                            'type' => $node['type'][$key],
                        ], $depth + 1);
                    }
                    return;
                }
                $count++;
                if ($count > $this->maxFiles || !is_string($node['tmp_name'])
                    || (!is_int($node['size']) && !(is_string($node['size']) && ctype_digit($node['size'])))
                    || (int) $node['size'] < 0 || !is_int($node['error']) || $node['error'] < 0 || $node['error'] > 8
                    || !is_string($node['name']) || !is_string($node['type'])
                ) {
                    throw new BadRequestException('Malformed uploaded file data');
                }
                if ($node['error'] === UPLOAD_ERR_OK
                    && ($node['tmp_name'] === '' || ($requireUploadedFiles && !is_uploaded_file($node['tmp_name'])))) {
                    throw new BadRequestException('Malformed uploaded file data');
                }
                return;
            }
            foreach ($node as $child) {
                $visit($child, $depth + 1);
            }
        };
        foreach ($files as $file) {
            $visit($file, 0);
        }
    }
}
