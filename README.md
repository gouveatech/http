# GouveaTech HTTP

PSR-based HTTP infrastructure for applications built on the GouveaTech PHP Framework. It provides bounded SAPI request creation, PSR-7 response helpers, routing, PSR-15 middleware, response emission, and a service provider integrated with GouveaTech Core.

The `0.1.0` release was the first stable public version. Version `0.2.2` is the current source-available release; `0.1.0` remains under its original MIT terms.

## Requirements

- PHP `>=8.1 <8.6` (PHP 8.1 through 8.5)
- Composer 2
- `gouveatech/core` `^0.2.1`

## Installation

Install the package with Composer:

```bash
composer require gouveatech/http:^0.2
```

Composer resolves `gouveatech/http` and its `gouveatech/core` dependency from Packagist. This package does not use a path repository or a local Core copy. Version `0.2.2` is source-available under the terms in [LICENSE](LICENSE); the published `0.1.0` release remains MIT.

## Quick start

Register application services before boot. Routes and controllers are application declarations; request data never selects a PHP class or method.

```php
use GouveaTech\Core\Application\Application;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Http\Provider\HttpServiceProvider;
use GouveaTech\Http\Routing\Router;

$configuration = new ConfigRepository(['app' => ['name' => 'Example']]);
$application = new Application($configuration);
$application->container()->instance(ConfigRepository::class, $configuration);

$provider = new HttpServiceProvider(
    configureRoutes: static function (Router $router, $container): void {
        $responses = $container->get(ResponseFactory::class);
        $router->get('/', static fn () => $responses->html('<h1>Hello</h1>'));
        $router->get('/api/health', static fn () => $responses->json(['status' => 'ok']));
        $router->get('/users/{id}', static fn ($request, array $parameters) => $responses->json([
            'user_id' => $parameters['id'],
        ]))->whereNumber('id')->name('users.show');
        $router->get('/account', static fn () => $responses->redirect('/docs#introduction', 303));
    },
);
$application->registerProvider($provider);
$application->boot();
$userUrl = $application->container()->get(Router::class)->url('users.show', ['id' => '42']);
$kernel = $provider->kernel();
try {
    $kernel->handleGlobalsAndEmit(
        $application->container()->get(\GouveaTech\Http\Factory\SapiRequestFactory::class),
        $application->container()->get(\GouveaTech\Http\Emitter\SapiResponseEmitter::class),
    );
} finally {
    $application->shutdown();
}
```

The example includes a static route, a constrained dynamic route, a named URL, and a local redirect fragment. For PSR-15 middleware, pass application-owned middleware instances to `HttpServiceProvider`'s `middleware` argument; see [Middleware](docs/MIDDLEWARE.md). Route and middleware registration belongs in application setup before boot.

For a complete runnable application, see [`examples/web`](examples/web/README.md).

## Delivered components

- PSR-7 messages and PSR-17 factories from Nyholm PSR-7.
- PSR-15 request handlers and middleware; PSR-11 controller resolution through Core.
- SAPI request creation with request size, header, tree-depth, and upload-count limits.
- HTML, JSON, text, empty, redirect, stream, and download response helpers.
- A deterministic router for GET, POST, PUT, PATCH, DELETE, HEAD, and OPTIONS, with route groups, constraints, names, and URL generation.
- A response emitter for the active PHP SAPI.
- A Core service provider and one `HTTP_REQUEST` work unit per dispatch, including emission through the SAPI entry point.

For already-created PSR-7 requests, `HttpKernel::handle()` returns a response without emitting it. Use `handleAndEmit()` to emit within the Core request scope, or `handleGlobalsAndEmit()` in a PHP front controller. See the [HTTP guide](docs/HTTP.md) for request and response contracts.

## Contracts and known limits

- Route declarations accept application-owned callables, PSR-15 handlers, or explicit `ControllerAction` service IDs and method names. There is no route-to-class autowiring.
- The router supports one path segment per parameter. It does not implement optional, wildcard, host-based, or regular-expression path syntax beyond per-parameter constraints.
- One trailing slash is canonicalized. Repeated separators in paths, malformed percent escapes, encoded path separators, dot segments, control characters, invalid UTF-8, and ambiguous double encoding are rejected.
- The SAPI adapter accepts origin-form request targets and the `OPTIONS *` form. It does not implement proxy trust configuration, method override, sessions, or application authentication.
- Request body limit defaults to 2 MiB; total normalized header data defaults to 16 KiB; at most 20 uploads and bounded input trees are accepted.
- The web example uses synthetic in-memory data that is recreated on every request; changes made by one request are not available to the next. It is not a persistence implementation.
- The initial release supports deployment at the web server document root. Installation under a URL subdirectory is not supported because the router has no configurable base path.
- The emitter does not implement HTTP byte ranges. For `206 Partial Content`, provide a stream containing only the selected bytes. Seekable streams are rewound to the beginning; non-seekable streams are emitted from their current cursor. A rewind failure can occur after status and headers have been sent.
- Per-route middleware definitions remain mutable after boot. Register them during application setup and treat route definitions as startup configuration.
- Forwarded headers are removed. Host data remains request input and must not be used to construct trusted absolute URLs. Configure trusted proxy and host handling in the hosting application.
- Authentication, authorization, CSRF protection, sessions, rate limiting, persistence, and business-input validation are application responsibilities.
- PHP-FPM/FastCGI and load testing were not included in release homologation. Validate the package in the SAPI and hosting environment used by your application.

See [Architecture](docs/ARCHITECTURE.md), [HTTP](docs/HTTP.md), [Routing](docs/ROUTING.md), [Middleware](docs/MIDDLEWARE.md), [Security](docs/SECURITY.md), and [Threat Model](docs/THREAT-MODEL.md).

## Development checks

```bash
composer install
composer check
composer validate --strict
```

The `check` script runs platform validation, PHP lint, PHPUnit, PHPStan, and the locked Composer security audit. The GitHub Actions matrix runs PHP 8.1–8.5 on Ubuntu and Windows. The Core integration test uses the public Packagist package pinned by `composer.lock`.

## License

Versions 0.2.0 through 0.2.2 are source-available under the MIT License, Commons Clause 1.0 and GouveaTech Commercial Integration and Attribution Addendum 1.0. They permit free use, study, modification, redistribution and integration into commercial software and paid SaaS products with substantial independent functionality, including where the package contributes substantially to product value. Selling or hosting the Software itself, or a substantially equivalent renamed or mechanically modified package, remains restricted. Preserve original notices and identify authorship accurately. The published 0.1.0 release remains under its original terms. This is not an OSI-approved Open Source license. See [LICENSE](LICENSE).
