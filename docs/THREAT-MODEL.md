# Threat Model

## Assets

- Integrity of the selected route and controller action.
- Confidentiality of exception details and scoped request services.
- Integrity of emitted status, headers, and response bodies.
- Bounded memory and CPU use while parsing request input and matching routes.

## Trust boundaries

```text
Untrusted client bytes -> web server / PHP SAPI -> SapiRequestFactory -> PSR-7 request
Application-owned route table + Core container -> middleware and handler
PSR-7 response -> SapiResponseEmitter -> client
```

The web server and PHP runtime are assumed to enforce their configured connection, timeout, and upload limits. `fromArrays()` callers are trusted adapters. Route declarations, registered services, and middleware are application code. Request headers and values are untrusted even after parsing.

## Threats and controls

| Threat | Control in this package | Residual responsibility |
|---|---|---|
| A request chooses an executable class/method | Only explicit registered route handlers and `ControllerAction` declarations are invoked | Review application route declarations and service registrations |
| Path traversal or ambiguous encoded separators | Reject dot segments, encoded slash/backslash, malformed escapes, controls, invalid UTF-8, repeated separators, and second-level escapes | Confirm proxy/web-server path normalization matches the application assumptions |
| Method confusion | No method-override behavior; supported methods are explicit; `Allow`, HEAD, OPTIONS, 404, and 405 behavior is deterministic | Add application-specific method policy where needed |
| Header injection / response splitting | Header token and control validation before emission; safe redirect helper | Do not write raw headers outside the emitter or reflect untrusted values |
| Open redirect | Redirect helper rejects absolute, scheme-relative, malformed, and encoded separator/control paths; local fragments are validated separately | Validate any custom redirect implementation |
| Memory exhaustion from request parsing | Body/header/tree/upload limits and bounded stream read | Align web-server limits; limits are configurable |
| Internal exception disclosure | Generic production 500; safe `HttpException` messages are explicit | Keep debug disabled and reporter logs access-controlled |
| Cross-request service leakage | One Core `HTTP_REQUEST` scope per dispatch; Core clears scoped services on return or exception; emission may remain within scope | Do not store per-request data in singleton application services |
| Host / proxy spoofing | Forwarded metadata stripped; Host is not used to generate named URLs | Hosting application must establish trusted host and proxy policy |

## Out of scope

This package does not implement authentication, authorization, sessions, CSRF controls, rate limiting, tenant resolution, request signing, malware scanning, TLS termination, or application business validation. Those controls must be selected and tested by the application that uses the HTTP layer.
