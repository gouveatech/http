<?php

declare(strict_types=1);

namespace GouveaTech\Http\Support;

use GouveaTech\Http\Exception\BadRequestException;
use GouveaTech\Http\Exception\InvalidRouteException;

/** Shared path validation for route definitions, matching, and URL generation. */
final class RoutePath
{
    /** @return array{path: string, segments: list<array{type: 'static'|'parameter', value: string, raw: string}>} */
    public static function definition(string $path): array
    {
        if ($path === '' || !str_starts_with($path, '/') || str_starts_with($path, '//')
            || str_contains($path, '?') || str_contains($path, '#')
            || preg_match('/[\x00-\x20\x7f\\\\]/', $path) === 1
            || preg_match('/[^\x21-\x7e]/', $path) === 1
        ) {
            throw new InvalidRouteException('Route paths must be safe origin-relative paths without a query or fragment.');
        }

        if ($path !== '/' && str_ends_with($path, '//')) {
            throw new InvalidRouteException('Repeated path separators are not allowed.');
        }
        $canonical = $path === '/' ? '/' : rtrim($path, '/');
        $rawSegments = $canonical === '/' ? [] : explode('/', substr($canonical, 1));
        $segments = [];
        $names = [];

        foreach ($rawSegments as $raw) {
            if ($raw === '') {
                throw new InvalidRouteException('Repeated path separators are not allowed.');
            }
            if (preg_match('/^\{([A-Za-z_][A-Za-z0-9_]*)\}$/D', $raw, $matches) === 1) {
                if (isset($names[$matches[1]])) {
                    throw new InvalidRouteException('A route parameter name may occur only once.');
                }
                $names[$matches[1]] = true;
                $segments[] = ['type' => 'parameter', 'value' => $matches[1], 'raw' => $raw];
                continue;
            }
            if (str_contains($raw, '{') || str_contains($raw, '}')) {
                throw new InvalidRouteException('Route parameters must occupy a complete path segment.');
            }

            self::validatePercentEncoding($raw, true);
            $value = rawurldecode($raw);
            if ($value === '.' || $value === '..'
                || str_contains($value, '/') || str_contains($value, '\\')
                || preg_match('//u', $value) !== 1
                || preg_match('/[\x00-\x1f\x7f]/', $value) === 1
                || preg_match('/%(?:[a-f0-9]{2})/i', $value) === 1
            ) {
                throw new InvalidRouteException('Route path contains an invalid or ambiguously encoded segment.');
            }
            $segments[] = ['type' => 'static', 'value' => $value, 'raw' => $raw];
        }

        return ['path' => $canonical, 'segments' => $segments];
    }

    /** @return list<string> Decoded path segments; a trailing slash is canonicalized. */
    public static function requestTarget(string $target): array
    {
        if ($target === '*') {
            return [];
        }
        if ($target === '' || strlen($target) > 8192 || !str_starts_with($target, '/')
            || str_starts_with($target, '//') || str_contains($target, '#')
            || preg_match('/[\x00-\x20\x7f\\\\]/', $target) === 1
            || preg_match('/[^\x21-\x7e]/', $target) === 1
        ) {
            throw new BadRequestException();
        }

        $path = explode('?', $target, 2)[0];
        if ($path === '' || !str_starts_with($path, '/')) {
            throw new BadRequestException();
        }
        if ($path !== '/' && str_ends_with($path, '//')) {
            throw new BadRequestException();
        }
        $canonical = $path === '/' ? '/' : rtrim($path, '/');
        if ($canonical === '/') {
            return [];
        }

        $segments = explode('/', substr($canonical, 1));
        $decoded = [];
        foreach ($segments as $segment) {
            if ($segment === '') {
                throw new BadRequestException();
            }
            self::validatePercentEncoding($segment, false);
            $value = rawurldecode($segment);
            if ($value === '.' || $value === '..'
                || str_contains($value, '/') || str_contains($value, '\\')
                || preg_match('//u', $value) !== 1
                || preg_match('/[\x00-\x1f\x7f]/', $value) === 1
                || preg_match('/%(?:[a-f0-9]{2})/i', $value) === 1
            ) {
                throw new BadRequestException();
            }
            $decoded[] = $value;
        }

        return $decoded;
    }

    private static function validatePercentEncoding(string $value, bool $definition): void
    {
        if (preg_match('/%(?![a-f0-9]{2})/i', $value) === 1) {
            if ($definition) {
                throw new InvalidRouteException('Route paths must use valid percent escapes.');
            }
            throw new BadRequestException();
        }

        if (preg_match('/%(?:2f|5c)/i', $value) === 1) {
            if ($definition) {
                throw new InvalidRouteException('Encoded slash and backslash characters are not allowed in route paths.');
            }
            throw new BadRequestException();
        }
    }
}
