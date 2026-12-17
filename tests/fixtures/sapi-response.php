<?php

declare(strict_types=1);

use GouveaTech\Http\Emitter\SapiResponseEmitter;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\Factory\Psr17Factory;

require dirname(__DIR__, 2) . '/vendor/autoload.php';
$emitterSource = getenv('GT_HTTP_TEST_EMITTER_SOURCE');
if (is_string($emitterSource) && $emitterSource !== '' && is_file($emitterSource)) {
    require $emitterSource;
}
$requestFactorySource = getenv('GT_HTTP_TEST_REQUEST_FACTORY_SOURCE');
if (is_string($requestFactorySource) && $requestFactorySource !== '' && is_file($requestFactorySource)) {
    require $requestFactorySource;
}

$case = is_string($_GET['case'] ?? null) ? $_GET['case'] : '';
$factory = new Psr17Factory();

if ($case === 'sapi-request') {
    $application = new GouveaTech\Core\Application\Application(new GouveaTech\Core\Config\ConfigRepository());
    $provider = new GouveaTech\Http\Provider\HttpServiceProvider(
        configureRoutes: static function (
            GouveaTech\Http\Routing\Router $router,
            GouveaTech\Core\Container\Container $container,
        ): void {
            $responses = $container->get(GouveaTech\Http\Factory\ResponseFactory::class);
            $router->get('/', static fn () => $responses->text('ok'));
        },
    );
    $application->registerProvider($provider);
    $application->boot();
    try {
        $provider->kernel()->handleGlobalsAndEmit(
            $application->container()->get(GouveaTech\Http\Factory\SapiRequestFactory::class),
            $application->container()->get(SapiResponseEmitter::class),
        );
    } finally {
        $application->shutdown();
    }
    exit;
}

$response = null;

if ($case === 'ready') {
    $response = new Response(200, ['X-Test-Ready' => 'yes'], 'ready');
} elseif (preg_match('/^location-(\d{3})$/D', $case, $matches) === 1) {
    $response = new Response((int) $matches[1], ['Location' => '/target', 'X-Test-Case' => $case], 'location-body');
} elseif (preg_match('/^authenticate-(\d{3})$/D', $case, $matches) === 1) {
    $response = new Response((int) $matches[1], ['WWW-Authenticate' => 'Bearer realm="test"', 'X-Test-Case' => $case], 'auth-body');
} elseif (preg_match('/^empty-(\d{3})$/D', $case, $matches) === 1) {
    $response = new Response((int) $matches[1], ['X-Test-Case' => $case]);
} elseif ($case === 'empty-redirect') {
    $response = new Response(302, ['Location' => '/target']);
} elseif (preg_match('/^body-(\d{1,6})$/D', $case, $matches) === 1) {
    $body = str_repeat('a', (int) $matches[1]);
    $response = new Response(200, ['Content-Length' => (string) strlen($body)], $body);
} elseif ($case === 'write-body') {
    $response = $factory->createResponse(200);
    $response->getBody()->write('written-body');
} elseif (in_array($case, ['stringified-body', 'middle-cursor', 'end-cursor'], true)) {
    $response = new Response(200, [], 'cursor-body');
    $body = $response->getBody();
    if ($case === 'stringified-body') {
        (string) $body;
    } elseif ($case === 'middle-cursor') {
        $body->seek(4);
    } else {
        $body->seek(0, SEEK_END);
    }
} else {
    $response = new Response(404, [], 'unknown test case');
}

ob_start();
(new SapiResponseEmitter())->emit($response);
$emittedBody = ob_get_clean();
header('X-Test-Emitter-Complete: yes');
echo $emittedBody;
