# Security Policy

## Reporting a vulnerability

Please report suspected vulnerabilities through GitHub's private security advisory workflow: <https://github.com/gouveatech/http/security/advisories/new>. Do not include credentials, customer data, or production request contents in a report.

## Security boundaries

This package provides HTTP transport and dispatch primitives. It does not provide authentication, authorization, CSRF protection, session management, trusted proxy configuration, tenant isolation, or business input validation. Applications must implement those policies explicitly.

The SAPI adapter bounds request parsing and strips `Forwarded` and `X-Forwarded-*` headers by default. Host values remain untrusted request data. Do not build trusted absolute links or security decisions from Host, cookies, query parameters, uploaded file metadata, or arbitrary headers without application policy.

Production exception responses hide internal exception messages. Set `debug: true` only in an isolated development environment. See [the security guide](docs/SECURITY.md) and [threat model](docs/THREAT-MODEL.md).
