# Architecture

## Layers

```text
PHP SAPI
  -> SapiRequestFactory -> PSR-7 ServerRequest
  -> HttpKernel -> Core HTTP_REQUEST work unit
  -> global PSR-15 middleware -> Router -> route middleware -> endpoint
  -> PSR-7 Response -> SapiResponseEmitter (inside the same work unit)
```

The package keeps HTTP transport, route matching, handler invocation, and application business rules separate. Routes are declared by application code; controllers and middleware are explicit services. The package does not infer a class or method name from a URL.

## Standards and implementation choices

- PSR-7 messages and all six PSR-17 factory contracts use Nyholm PSR-7. The implementation is small, actively usable on the minimum PHP line, and has a matching PSR-7 SAPI creator package.
- PSR-15 defines handlers and middleware. `MiddlewareQueue` composes middleware in declaration order.
- PSR-11 resolution uses the Core container. `ControllerAction` names an already registered service and an application-declared public method.
- `gouveatech/core:^0.1.0` supplies provider lifecycle, configuration, container scopes, and `WorkUnitType::HTTP_REQUEST`. Core source is not copied into this package.

The router is package-owned because the separately published GouveaTech Router exposes its own request and response types. Adapting those types at every boundary would obscure this package's PSR contracts. The HTTP router instead matches validated PSR-7 request targets and returns PSR-7 responses directly.

## Lifecycle and state

`HttpServiceProvider` registers factories, response helpers, request factory, emitter, router, and middleware queue. Its route callback runs during provider registration, after those HTTP services are available from the container. After application boot, `kernel()` returns the dispatch kernel.

Each `HttpKernel::handle()` call creates one Core `HTTP_REQUEST` work unit. `handleAndEmit()` and `handleGlobalsAndEmit()` keep response streaming and malformed SAPI input handling inside that same scope. Core closes scoped services when the callback returns or throws. Request-specific data must not be kept in singleton service properties.

## Response to SAPI

`SapiResponseEmitter` validates status and header bytes before writing headers, suppresses bodies for HEAD and bodyless status codes, and streams in bounded chunks. Applications can inject writer callbacks for deterministic tests. It does not buffer an entire response body.

## Supported boundaries

This library is infrastructure, not a complete web application framework. It does not provide persistence, templating, sessions, authentication, authorization, trusted proxy configuration, or application-specific validation. See the public [contracts and limits](../README.md#contracts-and-known-limits).
