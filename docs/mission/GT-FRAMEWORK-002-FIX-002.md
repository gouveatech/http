# GT-FRAMEWORK-002-FIX-002: final HTTP pre-release fixes

Date: 2026-12-17  
Repository: `gouveatech/http`  
Status: **completed; awaiting the independent focused review requested for this candidate**

## Candidate and scope

- Previously approved candidate: `d03cf15b0613ad18da3171621b201f7501c78298`.
- Corrected code candidate: `8ecd2cfa65b200aa2904da49baa5f27952a72e40`.
- The code change is limited to numeric SAPI header rejection and safe local redirect fragments. No Core, neighboring library, Composer dependency, Apache, or XAMPP configuration was changed.
- The candidate was pushed normally to `main`. No tag, GitHub Release, or Packagist publication was created, as required by this mission.

## N1: numeric header names

`SapiRequestFactory::normalizeHeaders()` now rejects non-string keys and canonical integer strings before copying the header into the normalized array:

```php
if (!is_string($name) || $name === (string) (int) $name) {
    throw new BadRequestException();
}
```

This prevents PHP from converting a header name such as `123`, `0`, or `-1` to an integer array key that later reaches `strtolower()`. The request factory raises `BadRequestException`, and the kernel emits a generic HTTP 400 response.

The regression test sends literal numeric header lines over a TCP socket to a private PHP built-in server. The fixture invokes `getallheaders()` through `handleGlobalsAndEmit()`; it does not construct the incoming header array in the test process.

| Raw header | `d03cf15` baseline | Corrected candidate |
|---|---:|---:|
| `123: x` | 500 | 400 |
| `0: x` | 500 | 400 |
| `-1: x` | 500 | 400 |

The baseline was reproduced by loading `SapiRequestFactory.php` from `d03cf15` into the same real-SAPI integration test. All three cases failed there with 500 where 400 was expected. All three pass against the corrected source on local PHP 8.5.13. The PHP 8.1–8.5 matrix also passed on both CI operating systems.

## R1: local redirect fragments

`ResponseFactory::redirect()` now separates the path, query, and optional fragment and validates each component. It accepts the requested local redirects:

- `/docs#secao`
- `/docs?lang=pt#introducao`
- `/account#profile`

The path continues through `RoutePath::requestTarget()`, preserving path traversal, ambiguous separator, encoded separator, control-byte, and malformed path escape checks. The query retains the existing behavior for encoded query values such as `%2F` and `%0A`, and malformed percent escapes remain rejected. Fragment escapes are validated separately; malformed escapes and encoded controls are rejected. Raw controls and spaces, backslashes, external and scheme-relative targets, and repeated fragment delimiters remain rejected.

Unit regressions cover all three accepted examples and unsafe external, CRLF, NUL, malformed-escape, encoded-control, traversal, repeated-separator, encoded-separator, backslash, and duplicate-fragment cases. Loading the previous `ResponseFactory.php` from `d03cf15` confirmed that it rejects `/docs#secao`; the same positive regression passes on the corrected candidate.

## R2–R4: documented contracts and limitations

- **R2, HTTP 206:** the application must provide a stream containing only the bytes for the requested range. The emitter rewinds seekable streams to the beginning before emitting; moving the cursor within a complete stream does not implement byte ranges. Automatic `Range` and `Content-Range` handling is not provided.
- **R3, rewind failure:** a seekable stream may throw while being rewound. The emitter sends status and headers before rewind, so the failure may occur after response headers have been sent; a replacement error response cannot be relied on.
- **R4, route middleware mutability:** individual route definitions remain mutable after boot, including through `Router::routes()`. Register routes and per-route middleware during application setup and treat them as startup configuration thereafter. The Router was not redesigned.

These points are documented in `docs/HTTP.md` and `docs/ROUTING.md`; redirect security behavior is also described in `docs/SECURITY.md` and `docs/THREAT-MODEL.md`.

## N9: Private Vulnerability Reporting

N9 is closed. The owner confirmed Private Vulnerability Reporting is enabled, consistent with the independent re-audit's public API check (`enabled: true`). This mission made no repository security-setting changes.

## Regression and integration results

- Numeric SAPI regression: **3 tests, 6 assertions passed** on local PHP 8.5.13; the previous candidate failed all three with 500.
- Redirect regressions: positive and negative fragment/path cases passed; the previous candidate rejected the positive `/docs#secao` case.
- Real PHP SAPI emitter suite for the previously approved B1–B3 behavior: **24 tests, 106 assertions passed**. It exercises status/header emission, empty and exact-size bodies, and streams whose cursor was written, stringified, or moved.
- Standalone demo on PHP 8.5.13's built-in server:

| Endpoint | Result |
|---|---:|
| `GET /` | 200 |
| `GET /hello/Capivara` | 200 |
| `GET /api/health` | 200 |
| `GET /api/products/1` | 200 |
| `POST /api/products` with synthetic JSON | 201 |

The demo server used a temporary local port and synthetic in-memory data; it was stopped after the checks.

## Quality, security, authorship, and CI

Local environment: Windows, PHP 8.5.13, Composer 2.9.5.

- `composer check`: passed — 66 tests, 234 assertions; 33 PHP files linted; PHPStan reported no errors; no security advisories were found.
- `composer validate --strict`: passed.
- `composer audit --locked`: passed; no vulnerability advisories found.
- GouveaTech Code Audit `scan --changed`: 10 files scanned, zero findings. The CI Code Audit job also passed.
- Git metadata audit for the code commit: one commit checked, zero findings. The commit author and committer are Angelo Gouvea; there is no AI signature or co-authorship.
- CI run for code candidate [`8ecd2cf`](https://github.com/gouveatech/http/actions/runs/50125126252): **11/11 jobs passed**, including PHP 8.1, 8.2, 8.3, 8.4, and 8.5 on Ubuntu and Windows, plus GouveaTech Code Audit.

## Remaining limitations

- Range request parsing and automatic byte-range response construction are outside the package scope; applications must supply the exact partial-content stream for 206 responses.
- A rewind failure may happen after status and headers are sent.
- Per-route middleware definitions are not frozen after boot and must be treated as startup configuration.
- Local runtime verification used PHP 8.5.13. The requested PHP 8.1–8.5 Ubuntu/Windows runtime matrix passed in CI; PHP-FPM/FastCGI was not separately exercised in this mission.

## Publication record

- Code-fix commit: `8ecd2cfa65b200aa2904da49baa5f27952a72e40`.
- Initial report publication commit: `a01570ee981fc19c30c63fafa6ad95b9ef3283a2` (documentation-only).
- Final report metadata update: a separate documentation-only commit records the initial publication SHA above.
- No tag, release, or Packagist version was created.
