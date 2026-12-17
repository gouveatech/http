# Security Guide

## Request boundaries

- Keep the SAPI body and header limits aligned with web-server limits. The default request body ceiling is 2 MiB; normalized headers are limited to 16 KiB.
- Use HTTPS at the trusted web server. Forwarded headers are stripped; there is no built-in trusted-proxy list or forwarded-protocol policy.
- Treat Host, cookies, query values, form values, headers, and upload names/types as untrusted. Do not use Host to build trusted absolute redirects or links.
- Do not enable method override unless an application defines a separately reviewed policy.
- Validate business input in controllers/services. The HTTP layer only validates transport framing, JSON structure, paths, and SAPI upload shape.

## Paths and redirects

Path matching rejects traversal segments, repeated separators (including more than one trailing slash), encoded slash/backslash, malformed escapes, invalid UTF-8, controls, and ambiguous double encoding. One trailing slash is canonicalized. Keep routing behind a web server that preserves the original request target; proxy normalization can change which bytes reach PHP.

Redirect helpers accept same-origin relative paths only and may include a local fragment, such as `/docs#introduction`. The path, query, and fragment are validated separately. Encoded query data such as `%2F` remains allowed; path ambiguity, raw controls, malformed escapes, encoded controls in fragments, and external locations are rejected. Do not bypass the helper with untrusted Location header values.

## Exceptions and headers

Production error handling returns a generic 500 message for unexpected failures. Do not set debug mode in a public environment. Reporter callbacks should log safely and must not include secrets or full sensitive request bodies.

Response header names and values are checked for invalid tokens and control bytes before SAPI output. Keep all output out of the front controller before calling the emitter.

## Uploads

The SAPI factory validates the structure and count of `$_FILES` entries and confirms successful temporary files are PHP uploads. This is not content validation. Applications must impose business-specific file size, type, storage, scanning, and access rules.

## Responsibility boundary

Authentication, authorization, CSRF protection, sessions, tenant isolation, trusted host/proxy configuration, rate limiting, and persistence are outside this package. See the [threat model](THREAT-MODEL.md).
