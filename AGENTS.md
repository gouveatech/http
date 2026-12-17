# Project instructions

This repository contains the `gouveatech/http` PHP library.

- Follow the GouveaTech operational protocol from the parent workspace and reserve the mission files before edits.
- Keep runtime compatibility at PHP `>=8.1 <8.6` and preserve PSR-7, PSR-15, PSR-17, and PSR-11 contracts.
- Use the published `gouveatech/core` package for integration. Do not add a path repository or copy Core sources here.
- Keep handlers explicit and request-specific state inside Core HTTP request work units.
- Never derive executable classes or methods from request data. Do not trust Host or forwarded headers by default.
- Tests and examples use synthetic data only. No database, authentication, sessions, or authorization implementation belongs here.
- Do not modify neighboring GouveaTech libraries as part of this repository.
