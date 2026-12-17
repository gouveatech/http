# Routing

## Registration

The router supports `get`, `post`, `put`, `patch`, `delete`, `head`, and `options`. Handlers must be an application-owned callable, a PSR-15 `RequestHandlerInterface`, or an explicit `ControllerAction` service ID and method. Controller services are resolved by the Core PSR-11 container.

```php
$router->get('/users/{id}', new ControllerAction(UserController::class, 'show'))
    ->whereNumber('id')
    ->name('users.show');

$router->group('/api/v1', static function (RouteGroup $routes): void {
    $routes->get('/health', $healthHandler)->name('health');
}, namePrefix: 'api.v1');

$url = $router->url('users.show', ['id' => '42'], ['tab' => 'profile']);
```

Register routes and their per-route middleware during application setup, before boot. Route objects returned by registration remain mutable after boot, including through `Router::routes()`; changing their middleware after boot can affect later requests. Treat route definitions as startup configuration and do not mutate them during request handling.

Parameter constraints can be added with `where`, `whereNumber`, `whereAlpha`, and `whereSlug`. A matched request receives a string parameter map at `Route::ATTRIBUTE_PARAMETERS` and the route name at `Route::ATTRIBUTE_NAME`.

## Precedence and conflicts

Matching is deterministic within each selected HTTP method:

1. Routes with more path segments are considered first.
2. At equal length, paths with more static segments are considered first; a static segment wins over a parameter at the same position.
3. Remaining ties retain registration order.

For a `HEAD` request, the router first searches all matching routes for an explicit `HEAD` route, then falls back to the best matching `GET` route. An explicit dynamic `HEAD` route can therefore be selected ahead of a static `GET` route; this method precedence is intentional.

Two routes with the same method and the same static/parameter shape are rejected at registration, even if their parameter names or constraints differ. This avoids a match whose result changes with registration order. Different HTTP methods may share a path.

## HTTP method behavior

- An unknown method receives `501 Not Implemented`.
- A known path with no matching method receives `405 Method Not Allowed` and a sorted `Allow` header.
- `HEAD` uses an explicit HEAD route first, then falls back to GET and suppresses the response body while retaining its known Content-Length.
- `OPTIONS` is generated for a matched path with an `Allow` header and an empty `204` response.
- `OPTIONS *` returns the union of configured route methods and standard HEAD/OPTIONS additions.
- An unmatched path receives `404 Not Found`.

## Path rules

Trailing slashes are canonicalized (`/items/` matches `/items`). Repeated separators, query or fragment in route definitions, malformed percent escapes, encoded slash/backslash, dot segments, control bytes, invalid UTF-8, and ambiguous second-level percent escapes are rejected. Parameters occupy exactly one segment; wildcard and optional parameters are not supported.

Named URL generation requires exactly the declared parameters and validates their constraints. Query parameters are encoded with RFC 3986 rules. Generated URLs are origin-relative and never infer a host from request data.
