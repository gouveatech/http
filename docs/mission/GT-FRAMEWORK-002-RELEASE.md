# GT-FRAMEWORK-002-RELEASE: GouveaTech HTTP v0.1.0

Date: 2026-12-17  
Repository: `gouveatech/http`  
Status: **Released and publicly homologated through Packagist.**

## Audited code and release commit

- Independently approved code candidate: `8ecd2cfa65b200aa2904da49baa5f27952a72e40`.
- Approved `src/` tree: `0edb3bddea56377be402b1d4caa7089afd2d5984`.
- Release documentation commit: `caa27f3def185970f5f816efff54e8eaab0c6091`.
- `src/` at the release commit has tree `0edb3bddea56377be402b1d4caa7089afd2d5984`, identical to the approved candidate.
- `tests/` also remains identical to the approved candidate at tree `47ff3b3dc056b51dab58f8dfda48f991e52a05f3`.
- The only release-commit changes are `README.md` and `CHANGELOG.md`. No source, test, example, dependency, or workflow files changed.

## GitHub tag and release

- Annotated tag: `v0.1.0`.
- Tag object SHA: `c1ebcd46a9e5e44b769487d5861c90dc01134ab8`.
- Tagged commit: `caa27f3def185970f5f816efff54e8eaab0c6091`.
- Tagger: Angelo Gouvea `<256850759+angelogouvea-lab@users.noreply.github.com>`.
- GitHub Release: [GouveaTech HTTP v0.1.0](https://github.com/gouveatech/http/releases/tag/v0.1.0).
- Release is public, stable, not a draft, not a prerelease, and is returned by GitHub's `releases/latest` endpoint.
- The repository workflow does not trigger on tags. The exact tagged commit passed the main-branch CI before tagging.

## Release documentation

`README.md` now contains Composer installation, PHP/Core requirements, a Core quick start, static and dynamic routes, named URL generation, a local fragment redirect, PSR-15 middleware guidance, request/response docs, MIT license, and release limitations. `CHANGELOG.md` records the stable `0.1.0` release dated 2026-12-17, delivered features, and applicable limitations. Both remain in English.

## Validation and CI

Local environment: Windows, PHP 8.5.13, Composer 2.9.5.

- `composer check`: passed — 66 tests, 234 assertions; 33 PHP files linted; PHPStan reported no errors; no security advisories were found.
- `composer validate --strict`: passed.
- `composer audit --locked`: passed; no vulnerability advisories found.
- GouveaTech Code Audit `scan --changed`: 2 changed files scanned, zero findings.
- Git metadata audit: 4 commits after the approved candidate checked, zero findings. Release commit author/committer and annotated tagger use the approved Angelo Gouvea identity; no AI signature or co-authorship.
- CI run for the release commit: [50131862075](https://github.com/gouveatech/http/actions/runs/50131862075), **11/11 jobs passed**: PHP 8.1–8.5 on Ubuntu and Windows, plus GouveaTech Code Audit.
- Public Packagist metadata confirms `gouveatech/core` v0.1.0, MIT, source reference `e03116a64232126ba6fedffca6709a9e9142c47c`. The HTTP package lock resolves this public dependency.
- Private Vulnerability Reporting is recorded as enabled in the approved final re-audit (N9 closed). No repository security settings were changed in this mission.

## Packagist publication and public consumer homologation

- Package URL: https://packagist.org/packages/gouveatech/http — HTTP 200.
- The public package page states: “This package is auto-updated.”
- Packagist metadata exposes v0.1.0 with MIT license, PSR-4 namespace `GouveaTech\Http\` mapped to `src/`, PHP `>=8.1 <8.6`, and Core `^0.1.0`.
- The published dependency requirements are Nyholm PSR-7 and PSR-7 Server plus PSR Container, HTTP Factory, HTTP Message, HTTP Server Handler, and HTTP Server Middleware. The public metadata source and dist references both point to `caa27f3def185970f5f816efff54e8eaab0c6091`.
- In a fresh temporary consumer outside the repository, with isolated Composer home/cache and no custom repositories, `composer require gouveatech/http:0.1.0` succeeded using Packagist. No path repository, symlink, local package copy, or development dependency substituted for the published package.
- The lockfile resolves `gouveatech/http v0.1.0` to source and dist reference `caa27f3def185970f5f816efff54e8eaab0c6091`, and `gouveatech/core v0.1.0` to source and dist reference `e03116a64232126ba6fedffca6709a9e9142c47c`. Both are MIT licensed. Composer reported no advisories.
- Consumer CLI integration passed: PSR-4 autoload, Core application boot, provider registration, route registration, named URL resolution, PSR-15 middleware, HTML and JSON responses, fragment redirect, 204 response, HTTP status handling, request-scoped isolation, and cleanup after exceptions.
- Consumer SAPI integration passed using PHP 8.5.13 built-in server: `/` 200, `/hello/Capivara` 200, `/api/health` 200, `/redirect` 303 with `Location: /docs#section`, `/empty` 204 with an empty body, and `/fail` 500 without leaking exception details. Middleware headers were present on the normal routes.
- No Packagist token or additional credential was requested or used. The owner completed package registration manually and automatic updates are active.

## Documentation correction discovered during consumer verification

- The copied v0.1.0 README quick start attempted to resolve `Router` before `Application::boot()`, before the provider registers the service. The consumer check reproduced this documentation ordering error.
- The README on `main` was corrected to boot the application before resolving `Router`. This is a documentation-only correction; no source, test, dependency, example, or workflow file changed.
- The published v0.1.0 tag remains immutable at `caa27f3def185970f5f816efff54e8eaab0c6091`; therefore its archived README retains the original ordering. The runtime integration results above use the public package code and pass. The corrected README is available on the current `main` branch.

## Remaining limitations

- No configurable URL base path; deployment must use the application's public directory as the web server document root.
- No automatic `Range` or `Content-Range` support; applications supply only the selected bytes for HTTP 206.
- Seekable streams are rewound before emission; non-seekable streams emit from their current cursor. Rewind failure may occur after status and headers have been sent.
- Per-route middleware definitions remain mutable after boot and must be treated as startup configuration.
- Authentication, authorization, CSRF, sessions, rate limiting, persistence, trusted proxy policy, and business validation belong to the application.
- PHP-FPM/FastCGI and load testing were not part of homologation.

## Publication record

- Release documentation commit: `caa27f3def185970f5f816efff54e8eaab0c6091`.
- Report's initial publication commit: `9e754cb2cd1faae22c29991ddb4777f0bf70369a` (documentation-only).
- Previous report metadata commit: `b3464147a47462a13f117f590c89698c90efa8ba` (documentation-only; CI run `50134045814`, 11/11 jobs passed).
- Release CI run: `50131862075`, 11/11 jobs passed.
- Public homologation closeout report commit: `5e2bf4ccd6adb4a6000c63c2156d4ae5abfd4aba`; CI run [`50138573515`](https://github.com/gouveatech/http/actions/runs/50138573515), 11/11 jobs passed.
- Packagist v0.1.0, automatic update, independent installation, and CLI/SAPI integration are confirmed. The stable release remains the latest GitHub release.
