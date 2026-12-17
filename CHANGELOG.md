# Changelog

All notable changes to this project are documented here.

## Unreleased

- Initial implementation of the GouveaTech HTTP layer, pending independent review before publication.
- Added PSR-7/17 message factories, bounded SAPI requests, response helpers and emission.
- Added deterministic routing, route groups, named URLs, PSR-15 middleware, and explicit Core container controller actions.
- Integrated dispatch and SAPI emission with Core `WorkUnitType::HTTP_REQUEST` scopes.
- Added the standalone synthetic web example, tests, security documentation, and CI workflow.
