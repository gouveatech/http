<?php

declare(strict_types=1);

use GouveaTech\Core\Application\Application;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Lifetime;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Http\Provider\HttpServiceProvider;
use GouveaTech\Http\Routing\ControllerAction;
use GouveaTech\Http\Routing\Router;
use GouveaTech\Http\Examples\Web\DemoRequestContext;
use GouveaTech\Http\Examples\Web\ProductCatalog;
use GouveaTech\Http\Examples\Web\ProductController;
use GouveaTech\Http\Examples\Web\RequestContextMiddleware;

$packageRoot = dirname(__DIR__, 3);
$autoloadCandidates = [
    $packageRoot . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php',
    dirname($packageRoot, 3) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php',
];
$composerAutoloader = null;
foreach ($autoloadCandidates as $candidate) {
    if (is_file($candidate)) {
        $composerAutoloader = $candidate;
        break;
    }
}
if ($composerAutoloader === null) {
    throw new \RuntimeException('The HTTP example could not find the Composer autoloader.');
}
require $composerAutoloader;
require dirname(__DIR__) . '/src/DemoRequestContext.php';
require dirname(__DIR__) . '/src/ProductCatalog.php';
require dirname(__DIR__) . '/src/RequestContextMiddleware.php';
require dirname(__DIR__) . '/src/ProductController.php';

$configuration = new ConfigRepository(require dirname(__DIR__) . '/config/app.php');
$application = new Application($configuration);
$container = $application->container();
$container->instance(ConfigRepository::class, $configuration);
$container->instance(ProductCatalog::class, new ProductCatalog());
$container->bind(DemoRequestContext::class, lifetime: Lifetime::SCOPED);
$container->bind(ProductController::class, lifetime: Lifetime::TRANSIENT);
$provider = new HttpServiceProvider(
    configureRoutes: static function (Router $router, $container): void {
        $responses = $container->get(ResponseFactory::class);
        $router->get('/', static fn () => $responses->html(
            '<!doctype html><html lang="en"><meta charset="utf-8"><title>GouveaTech HTTP</title>'
            . '<h1>GouveaTech HTTP demo</h1><p>Try <a href="/hello/Capivara">/hello/Capivara</a> or <code>/api/health</code>.</p></html>',
        ));
        $router->get('/hello/{name}', static fn ($request, array $parameters) => $responses->html(
            '<p>Hello, ' . htmlspecialchars($parameters['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '.</p>',
        ))->whereSlug('name')->name('hello');
        $router->get('/api/health', static fn ($request) => $responses->json([
            'status' => 'ok',
            'application' => $container->get(ConfigRepository::class)->get('app.name'),
            'request_id' => $request->getAttribute('demo.request_id'),
        ]));
        $router->get('/api/products/{id}', new ControllerAction(ProductController::class, 'show'))
            ->whereNumber('id')->name('products.show');
        $router->post('/api/products', new ControllerAction(ProductController::class, 'create'));
    },
    middleware: [new RequestContextMiddleware($container)],
    debug: false,
);

$application->registerProvider($provider);
$application->boot();
$kernel = $provider->kernel();

try {
    $kernel->handleGlobalsAndEmit(
        $container->get(\GouveaTech\Http\Factory\SapiRequestFactory::class),
        $container->get(\GouveaTech\Http\Emitter\SapiResponseEmitter::class),
    );
} finally {
    $application->shutdown();
}
