# Changelog

All notable changes to this project are documented here.

## 0.2.3 - 2026-12-28

- Make the public archive comparison independent of Windows `core.autocrlf` so the Packagist ZIP is checked consistently on Windows and Ubuntu.
- Preserve the installed-example correction from 0.2.1 and the source-available terms introduced in 0.2.0.

## 0.2.2 - 2026-12-28

- Correct the public Packagist regression workflow so runner temporary paths are resolved in step scope and release tags can execute the full consumer matrix.
- Preserve the source-available terms introduced in 0.2.0 and the installed-example correction from 0.2.1.

## 0.2.1 - 2026-12-28

- Fix the installed web example so it loads the consumer's Composer autoloader when run from `vendor/gouveatech/http`.
- Add a regression that runs the distributed example in an isolated Composer consumer layout.
- Preserve the source-available terms introduced in 0.2.0; the published 0.1.0 release remains under its original terms.

## 0.2.0 - 2026-12-27

- Apply the approved GouveaTech source-available license terms. The published 0.1.0 release remains under its original terms.
- Update the Core integration requirement to the public `^0.2.1` series and the Composer install guidance to `^0.2`.
- No PHP API or runtime requirements changed.

## [0.1.0] - 2026-12-17

First stable public release of the GouveaTech HTTP layer, licensed under MIT.

### Added

- PSR-7 messages, PSR-17 factories, PSR-15 handlers and middleware, and PSR-11 controller resolution through GouveaTech Core.
- Bounded PHP SAPI request creation, safe request validation, response helpers, and SAPI response emission.
- Deterministic routing for GET, POST, PUT, PATCH, DELETE, HEAD, and OPTIONS, with route groups, constraints, named routes, and URL generation.
- Core `HTTP_REQUEST` work-unit integration, including request-scoped services through response emission.
- An in-memory synthetic web example, security guidance, and PHP 8.1–8.5 CI on Ubuntu and Windows.

### Contracts and limitations

- Deployment under a URL subdirectory is not supported; configure the web server document root at the application's public directory.
- Automatic `Range` and `Content-Range` support is not included. For a 206 response, the application supplies a stream containing only the selected bytes. Seekable streams are rewound before emission; non-seekable streams start at their current cursor. A rewind failure may occur after status and headers have been sent.
- Per-route middleware definitions remain mutable after boot and must be treated as application startup configuration.
- Authentication, authorization, sessions, trusted proxy policy, persistence, and business validation belong to the application. PHP-FPM/FastCGI and load testing were not part of this release's homologation.
