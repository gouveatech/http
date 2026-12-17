# Middleware

Middleware implements PSR-15 `MiddlewareInterface`. The queue validates its entries and composes them in declaration order: the first middleware is outermost on the request and last on the response.

```php
$provider = new HttpServiceProvider(
    configureRoutes: $configureRoutes,
    middleware: [$requestIdMiddleware, $metricsMiddleware],
);
```

The provider installs centralized error handling outside global middleware. Route and group middleware run only after a route matches; route middleware is nested in declaration order around that endpoint. Any middleware can short-circuit by returning a response without invoking its next handler.

Global middleware can be appended while providers register services. The queue is frozen when the HTTP provider boots; later `append()` calls throw `LogicException`, so a request cannot change the pipeline for subsequent requests.

`handleGlobalsAndEmit()` converts request parsing failures (including 400 and 413) directly into safe error responses before entering the global middleware queue. Those responses do not receive headers added by global middleware, such as application-specific security or CORS headers. Automatic `OPTIONS` and `OPTIONS *` responses pass through global middleware, but they do not match a route and therefore skip group and route middleware. This describes the current pipeline behavior; it does not add middleware behavior to those responses.

Use request attributes for dispatch-local annotations. Resolve request-specific services from Core scoped bindings while the request's `HTTP_REQUEST` work unit is active. Do not put request state in a singleton middleware property.

`HttpException` carries an intentional public status and message. Other throwables become `500 Internal Server Error` in production. An optional reporter receives failures; errors thrown by the reporter are suppressed to preserve the safe HTTP response. Debug output is opt-in and must not be enabled in production.
