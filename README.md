# GouveaTech HTTP

PSR-based HTTP infrastructure for applications built on the GouveaTech PHP Framework. It provides bounded SAPI request creation, PSR-7 response helpers, routing, PSR-15 middleware, response emission, and a service provider integrated with the published GouveaTech Core.

## Requirements

- PHP 8.1 through 8.5
- Composer 2
- `gouveatech/core` 0.1.x

## Installation

Once the package is available on Packagist, install it with Composer:

```bash
composer require gouveatech/http:^0.1
```

`gouveatech/core` is a normal Composer dependency and is resolved from Packagist. This repository does not use a path repository or a local Core copy.

## Quick start

Register application services before boot. Routes and controllers are application declarations; request data never selects a PHP class or method.

```php
use GouveaTech\Core\Application\Application;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Lifetime;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Http\Provider\HttpServiceProvider;
use GouveaTech\Http\Routing\Router;

$configuration = new ConfigRepository(['app' => ['name' => 'Example']]);
$application = new Application($configuration);
$application->container()->instance(ConfigRepository::class, $configuration);
$application->container()->bind(RequestContext::class, lifetime: Lifetime::SCOPED);

$provider = new HttpServiceProvider(
    configureRoutes: static function (Router $router, $container): void {
        $responses = $container->get(ResponseFactory::class);
        $router->get('/', static fn () => $responses->html('<h1>Hello</h1>'));
        $router->get('/api/health', static fn () => $responses->json(['status' => 'ok']));
    },
);

$application->registerProvider($provider);
$application->boot();
$kernel = $provider->kernel();
$kernel->handleGlobalsAndEmit(
    $application->container()->get(\GouveaTech\Http\Factory\SapiRequestFactory::class),
    $application->container()->get(\GouveaTech\Http\Emitter\SapiResponseEmitter::class),
);
$application->shutdown();
```

For a complete runnable application, see [`examples/web`](examples/web/README.md).

## Delivered components

- PSR-7 messages and PSR-17 factories from Nyholm PSR-7.
- PSR-15 request handlers and middleware; PSR-11 controller resolution through Core.
- SAPI request creation with request size, header, tree-depth, and upload-count limits.
- HTML, JSON, text, empty, redirect, stream, and download response helpers.
- A deterministic router for GET, POST, PUT, PATCH, DELETE, HEAD, and OPTIONS, with route groups, constraints, names, and URL generation.
- A response emitter for the active PHP SAPI.
- A Core service provider and one `HTTP_REQUEST` work unit per dispatch, including emission through the SAPI entry point.

## Contracts and known limits

- Route declarations accept application-owned callables, PSR-15 handlers, or explicit `ControllerAction` service IDs and method names. There is no route-to-class autowiring.
- The router supports one path segment per parameter. It does not implement optional, wildcard, host-based, or regular-expression path syntax beyond per-parameter constraints.
- One trailing slash is canonicalized. Repeated separators in paths, malformed percent escapes, encoded path separators, dot segments, control characters, invalid UTF-8, and ambiguous double encoding are rejected.
- The SAPI adapter accepts origin-form request targets and the `OPTIONS *` form. It does not implement proxy trust configuration, method override, sessions, or application authentication.
- Request body limit defaults to 2 MiB; total normalized header data defaults to 16 KiB; at most 20 uploads and bounded input trees are accepted.
- The web example uses synthetic in-memory data that is recreated on every request; changes made by one request are not available to the next. It is not a persistence implementation.
- The initial release supports deployment at the web server document root. Installation under a URL subdirectory is not supported because the router has no configurable base path.
- Forwarded headers are removed. Host data remains request input and must not be used to construct trusted absolute URLs. Configure trusted proxy and host handling in the hosting application.

See [Architecture](docs/ARCHITECTURE.md), [HTTP](docs/HTTP.md), [Routing](docs/ROUTING.md), [Middleware](docs/MIDDLEWARE.md), and [Security](docs/SECURITY.md).

## Development checks

```bash
composer install
composer check
composer validate --strict
```

The `check` script runs platform validation, PHP lint, PHPUnit, PHPStan, and the locked Composer security audit. The GitHub Actions matrix runs PHP 8.1–8.5 on Ubuntu and Windows. The Core integration test uses the public Packagist package pinned by `composer.lock`.

## License

MIT. See [LICENSE](LICENSE).
