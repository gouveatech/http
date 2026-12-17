<?php

declare(strict_types=1);

namespace GouveaTech\Http\Provider;

use Closure;
use GouveaTech\Core\Application\Application;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Provider\ServiceProvider;
use GouveaTech\Http\Emitter\SapiResponseEmitter;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Http\Factory\SapiRequestFactory;
use GouveaTech\Http\Kernel\HttpKernel;
use GouveaTech\Http\Middleware\ErrorHandlingMiddleware;
use GouveaTech\Http\Middleware\MiddlewareQueue;
use GouveaTech\Http\Routing\ControllerResolver;
use GouveaTech\Http\Routing\Router;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7Server\ServerRequestCreator;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\UploadedFileFactoryInterface;
use Psr\Http\Message\UriFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;
use RuntimeException;

/** Registers the HTTP layer with Core and exposes the request-aware kernel after bootstrap. */
final class HttpServiceProvider implements ServiceProvider
{
    private ?Closure $configureRoutes;
    private ?Closure $reporter;
    private ?object $providedFactory;
    private ?HttpKernel $kernel = null;
    private ?Router $router = null;
    private ?MiddlewareQueue $pipeline = null;
    private ?ResponseFactory $responses = null;
    private ?SapiRequestFactory $requests = null;
    private ?SapiResponseEmitter $emitter = null;

    /** @param list<mixed> $middleware */
    public function __construct(
        ?callable $configureRoutes = null,
        array $middleware = [],
        private readonly bool $debug = false,
        ?callable $reporter = null,
        ?object $psr17Factory = null,
    ) {
        $this->configureRoutes = $configureRoutes === null ? null : Closure::fromCallable($configureRoutes);
        $this->reporter = $reporter === null ? null : Closure::fromCallable($reporter);
        $this->providedFactory = $psr17Factory;
        $validatedMiddleware = [];
        foreach ($middleware as $item) {
            if (!$item instanceof MiddlewareInterface) {
                throw new RuntimeException('Every global middleware must implement PSR-15 MiddlewareInterface.');
            }
            $validatedMiddleware[] = $item;
        }
        $this->globalMiddleware = $validatedMiddleware;
    }

    /** @var list<MiddlewareInterface> */
    private array $globalMiddleware = [];

    public function id(): string
    {
        return 'gouveatech.http';
    }

    /** @return list<string> */
    public function dependencies(): array
    {
        return [];
    }

    public function register(Container $container, ConfigRepository $configuration): void
    {
        $factory = $this->resolveFactory($container);
        foreach ([
            RequestFactoryInterface::class,
            ResponseFactoryInterface::class,
            ServerRequestFactoryInterface::class,
            StreamFactoryInterface::class,
            UploadedFileFactoryInterface::class,
            UriFactoryInterface::class,
        ] as $contract) {
            if (!$container->has($contract)) {
                $container->instance($contract, $factory);
            }
        }

        $this->responses = new ResponseFactory($factory, $factory);
        $this->requests = new SapiRequestFactory(
            new ServerRequestCreator($factory, $factory, $factory, $factory),
        );
        $this->emitter = new SapiResponseEmitter();
        $this->router = new Router($this->responses, new ControllerResolver($container));
        $this->registerService($container, ResponseFactory::class, $this->responses);
        $this->registerService($container, SapiRequestFactory::class, $this->requests);
        $this->registerService($container, SapiResponseEmitter::class, $this->emitter);
        $this->registerService($container, Router::class, $this->router);
        if ($this->configureRoutes !== null) {
            ($this->configureRoutes)($this->router, $container, $configuration);
        }
        $errors = new ErrorHandlingMiddleware($this->responses, $this->debug, $this->reporter);
        $this->pipeline = new MiddlewareQueue([$errors, ...$this->globalMiddleware]);

        $this->registerService($container, MiddlewareQueue::class, $this->pipeline);
    }

    public function boot(Application $application): void
    {
        if ($this->router === null || $this->pipeline === null || $this->responses === null) {
            throw new RuntimeException('HTTP services were not registered before provider boot.');
        }
        $this->pipeline->freeze();
        $errors = new ErrorHandlingMiddleware($this->responses, $this->debug, $this->reporter);
        $this->kernel = new HttpKernel($application, $this->pipeline, $this->router, $errors);
    }

    public function shutdown(Application $application): void
    {
        $this->kernel = null;
    }

    public function kernel(): HttpKernel
    {
        if ($this->kernel === null) {
            throw new RuntimeException('The Core application must be booted before the HTTP kernel can be used.');
        }

        return $this->kernel;
    }

    /** @return list<string> */
    private function factoryContracts(): array
    {
        return [
            RequestFactoryInterface::class,
            ResponseFactoryInterface::class,
            ServerRequestFactoryInterface::class,
            StreamFactoryInterface::class,
            UploadedFileFactoryInterface::class,
            UriFactoryInterface::class,
        ];
    }

    private function resolveFactory(Container $container): RequestFactoryInterface&ResponseFactoryInterface&ServerRequestFactoryInterface&StreamFactoryInterface&UploadedFileFactoryInterface&UriFactoryInterface
    {
        $registered = null;
        foreach ($this->factoryContracts() as $contract) {
            if (!$container->has($contract)) {
                continue;
            }
            $candidate = $container->get($contract);
            if (!is_object($candidate) || ($registered !== null && $registered !== $candidate)) {
                throw new RuntimeException('PSR-17 factory contracts must resolve to one shared factory object.');
            }
            $registered = $candidate;
        }

        $factory = $this->providedFactory ?? $registered ?? new Psr17Factory();
        if ($registered !== null && $registered !== $factory) {
            throw new RuntimeException('The supplied PSR-17 factory conflicts with the Core container registration.');
        }
        if (!$factory instanceof RequestFactoryInterface
            || !$factory instanceof ResponseFactoryInterface
            || !$factory instanceof ServerRequestFactoryInterface
            || !$factory instanceof StreamFactoryInterface
            || !$factory instanceof UploadedFileFactoryInterface
            || !$factory instanceof UriFactoryInterface
        ) {
            throw new RuntimeException('The configured PSR-17 factory must implement all six HTTP factory interfaces.');
        }

        return $factory;
    }

    private function registerService(Container $container, string $id, object $service): void
    {
        if ($container->has($id)) {
            throw new RuntimeException("The Core container already has an entry for '{$id}'.");
        }
        $container->instance($id, $service);
    }
}
