# GT-FRAMEWORK-002 — HTTP Layer Implementation Report

**Status:** implementation pushed and CI approved; ready for independent review. No tag, GitHub Release, or Packagist publication was created in this mission.

## Repository and candidate

- Repository: <https://github.com/gouveatech/http>
- Branch: `main`
- Candidate code commit: `bd4d5634e18e4888536e23ca430c18f962bdb4f0` (`feat: add GouveaTech HTTP foundation`)
- Candidate commit author and committer: `Angelo Gouvea <256850759+angelogouvea-lab@users.noreply.github.com>`
- GitHub Actions run: [CI run 50102455129](https://github.com/gouveatech/http/actions/runs/50102455129)
- Planned first package version: `0.1.0`, pending independent review and a separately authorized release mission.

## Architecture and dependencies

- PSR-7 messages and the six PSR-17 factory contracts use Nyholm PSR-7 (`1.8.3`) and Nyholm PSR-7 Server (`1.1.0`).
- PSR-15 handlers and middleware define dispatch and the middleware pipeline.
- PSR-11 controller resolution uses the published GouveaTech Core container; route declarations name only application-registered services and methods.
- Composer requires `gouveatech/core:^0.1.0`. `composer.lock` resolves public Core `v0.1.0` at `e03116a64232126ba6fedffca6709a9e9142c47c`; there is no path repository or copied Core source.
- A package-owned router returns PSR-7 responses directly. The existing standalone GouveaTech Router has its own request and response types, so adapting it would obscure the PSR boundary.
- Each dispatch runs in Core `WorkUnitType::HTTP_REQUEST`. The SAPI front-controller methods keep response emission in the same scope. The integration test confirms scoped service isolation over consecutive requests and cleanup after an exception.

## Delivered components

- Bounded SAPI request creation, normalized headers, cookies, query and parsed bodies, uploads, and JSON validation.
- PSR-7 response helpers for HTML, JSON, text, empty responses, redirects, streams, and downloads; a streaming SAPI response emitter.
- GET, POST, PUT, PATCH, DELETE, HEAD, and OPTIONS routing; dynamic segment constraints; named routes and URL generation; nested groups; route and group middleware; deterministic matching; automatic HEAD and OPTIONS behavior; 404, 405, `Allow`, and unsupported-method responses.
- Global and route-level PSR-15 middleware, centralized safe exception handling, explicit handler/controller resolution, and the Core service provider.
- English README and API guides, security policy and threat model, Composer quality scripts, CI, and a standalone synthetic web example with all five requested endpoints.

## Local verification

Environment: PHP `8.5.13`, Composer `2.9.5`.

- `composer validate --strict`: passed.
- `composer check`: passed, including platform requirements, PHP lint, PHPUnit, PHPStan level 8 over `src/` and `examples/web/`, and `composer audit --locked`.
- PHPUnit: **25 tests, 65 assertions, all passed**.
- PHP lint: **29 PHP files passed**.
- PHPStan: no errors.
- Composer security audit: no vulnerability advisories found.
- GouveaTech Code Audit `scan --changed`: 49 files scanned, zero findings.
- Git metadata audit: one initial commit checked, zero findings. The repository had no `origin/main` before its first push, so `origin/main..HEAD` was unavailable; the initial commit was audited with `--range HEAD` and the required policy file.
- Core integration test installed and used the public Packagist dependency locked in Composer; it did not use local Core code or a path repository.

## HTTP demonstration

The example was started with PHP's embedded HTTP server and exercised using synthetic data. Observed results:

| Request | Result |
|---|---|
| `GET /` | `200`, HTML |
| `GET /hello/Capivara` | `200`, escaped HTML greeting |
| `GET /api/health` twice | `200`; distinct request-scoped IDs |
| `GET /api/products/1` | `200`, sample JSON product |
| Valid `POST /api/products` | `201`, JSON and named-route `Location` |
| Invalid product body | `422` |
| Missing product | `404` |
| `DELETE /api/products` | `405`, `Allow: OPTIONS, POST` |
| `HEAD /` | `200`, empty response body |

The local Apache instance uses `C:\xampp\htdocs` as its document root. The package therefore appeared under a nested URL prefix, while the demo routes are root-relative; the Apache request reached the front controller but returned the router's `404`. No Apache configuration, aliases, or running services were changed. The complete route homologation passed through the embedded server. To exercise Apache with the documented setup, set `examples/web/public` as the document root and enable the included rewrite rules.

## CI and audit result

GitHub Actions run `50102455129` completed successfully in all **10 PHP/OS combinations** (PHP 8.1–8.5 on Ubuntu and Windows) and the GouveaTech Code Audit job. Each matrix job installed dependencies with Composer from Packagist and ran `composer check`. The remote `main` SHA matches the candidate code commit.

## Security posture and limitations

- The Composer audit reported no advisories; Code Audit reported zero findings.
- The tests cover unsafe encoded paths, malformed JSON and uploads, request limits, header control characters, redirect validation, response-header injection prevention, production error-message hiding, and request-scope cleanup.
- This package does not implement authentication, authorization, sessions, CSRF protection, persistence, tenant resolution, rate limiting, trusted proxy configuration, or business validation.
- The demo catalog is synthetic and in-memory. Request and header size limits are configurable and default to 2 MiB and 16 KiB. Forwarded headers are stripped; Host remains untrusted request input.
- Routing supports single-segment parameters and per-parameter constraints; optional, wildcard, and host-based routes are not included.
- Apache testing against the current nested document-root mapping remains unverified at the expected route root, as described above.

## Final package state

The initial implementation is on public GitHub `main`, its complete CI matrix is green, and its candidate commit is ready for Claudinho's independent audit. The repository has no release tag, GitHub Release, or Packagist package version for `gouveatech/http` yet.
