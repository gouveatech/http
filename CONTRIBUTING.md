# Contributing

## Scope

Keep this package focused on HTTP messages, SAPI integration, routing, middleware, and its integration with the published GouveaTech Core. Persistence, templates, authentication, sessions, authorization, and application-specific policies belong in separate packages or applications.

## Local workflow

1. Use PHP 8.1 or later and Composer 2.
2. Install the locked dependencies with `composer install`.
3. Add focused PHPUnit coverage for behavior and security boundaries.
4. Run `composer check` and `composer validate --strict`.
5. Keep examples runnable and use synthetic data only.

## Compatibility and review

- Preserve PSR-7, PSR-15, PSR-17, and PSR-11 contracts.
- Keep `gouveatech/core` as a public Composer dependency; do not add path repositories or copy its sources.
- Do not add dependencies unless the existing contracts cannot reasonably provide the behavior.
- Do not add generated files, local environment data, credentials, or customer data.
- Explain behavior changes, test evidence, security implications, and known limitations in the change description.
