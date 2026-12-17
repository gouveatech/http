# GT-FRAMEWORK-002-RELEASE: GouveaTech HTTP v0.1.0

Date: 2026-12-17  
Repository: `gouveatech/http`  
Status: **GitHub release published; Packagist registration and public consumer homologation are blocked pending manual owner registration. The mission is not yet complete.**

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

## Packagist status and blocked homologation

- Package URL: https://packagist.org/packages/gouveatech/http
- Public Packagist metadata endpoint returned HTTP 404: `"404 not found, no packages here"`.
- The package is not yet listed, so Packagist cannot expose v0.1.0, metadata, or automatic updates. The independent `composer require gouveatech/http:0.1.0` consumer and post-install integration checks have not been run.
- Per mission instructions, the package must be submitted manually by the owner at https://packagist.org/packages/submit with repository URL `https://github.com/gouveatech/http`. No Packagist token, credential, or secret was requested or used.
- Once the owner confirms registration, resume with a clean, isolated Packagist-only consumer; verify source and dist references against the tag, install v0.1.0 and Core, then run the listed Core/HTTP lifecycle and real `php -S` integration checks. Update this report with the observed Packagist metadata, installation, and integration results.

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
- Packagist installation, automatic update verification, and public integration remain pending owner registration.
