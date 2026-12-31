<?php

/**
 * Point Framework (https://point.madalinmariusstan.dev).
 *
 * @license https://github.com/trypoint/point/blob/main/LICENSE (MIT License)
 */

declare(strict_types=1);

namespace Point;

use HttpSoft\Message\StreamFactory;
use LogicException;
use Point\Interfaces\EmitterInterface;
use Point\Interfaces\RouteInterface;
use Point\Interfaces\RouterInterface;
use Point\Interfaces\ServerRequestCreatorInterface;
use Point\Middleware\BasePathMiddleware;
use Point\Middleware\EndpointMiddleware;
use Point\Middleware\ErrorExceptionMiddleware;
use Point\Middleware\ExceptionLoggingMiddleware;
use Point\Middleware\FormBodyParserMiddleware;
use Point\Middleware\HeadMethodMiddleware;
use Point\Middleware\HtmlExceptionMiddleware;
use Point\Middleware\JsonBodyParserMiddleware;
use Point\Middleware\JsonExceptionMiddleware;
use Point\Middleware\PlainTextExceptionMiddleware;
use Point\Middleware\RoutingMiddleware;
use Point\Middleware\XmlBodyParserMiddleware;
use Point\Middleware\XmlExceptionMiddleware;
use Point\Routing\PipelineRunner;
use Point\Routing\RouteCollectionTrait;
use Point\Routing\RouteGroup;
use Point\Routing\Router;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

/**
 * App
 *
 * The main application class for Point framework, responsible for routing, middleware handling, and
 * running the application. It provides methods for defining routes, adding middleware, and managing
 * the application's lifecycle, including handling HTTP requests and emitting responses.
 *
 * @api
 */
class App implements RequestHandlerInterface
{
    use RouteCollectionTrait;

    /**
     * Current Point Framework version.
     *
     * @var string
     */
    public const VERSION = '0.2.2';

    /**
     * The dependency injection container instance.
     */
    private ContainerInterface $container;

    /**
     * The emitter instance for sending the HTTP response to the client.
     */
    private EmitterInterface $emitter;

    /**
     * The request handler responsible for processing the request through middleware and routing.
     */
    private RequestHandlerInterface $requestHandler;

    /**
     * The router instance for handling route definitions and matching.
     */
    private RouterInterface $router;

    /**
     * The server request creator instance.
     */
    private ServerRequestCreatorInterface $serverRequestCreator;

    /**
     * Whether automatic default middleware is enabled.
     *
     * @var bool
     */
    private bool $defaultsEnabled = false;

    /**
     * Whether error middleware was explicitly registered by the user.
     *
     * @var bool
     */
    private bool $errorMiddlewareRegistered = false;

    /**
     * The constructor.
     *
     * Initializes the Point application with the provided container, request creator,
     * request handler, router, and emitter.
     *
     * @param ContainerInterface $container The dependency injection container
     */
    public function __construct(ContainerInterface $container)
    {
        $this->container = $container;
        $this->serverRequestCreator = $container->get(ServerRequestCreatorInterface::class);
        $this->requestHandler = $container->get(RequestHandlerInterface::class);
        $this->router = $container->get(RouterInterface::class);
        $this->emitter = $container->get(EmitterInterface::class);
    }

    /**
     * Add a new middleware to the stack.
     */
    public function add(MiddlewareInterface|callable|string $middleware) : self
    {
        $this->router->add($middleware);

        return $this;
    }

    /**
     * Add a set of default error handling middleware.
     *
     * @param bool $displayErrorDetails
     * @param bool $logErrors
     * @param bool $logErrorDetails
     * @param LoggerInterface|null $logger
     *
     * @return self
     */
    public function addErrorMiddleware(
        bool $displayErrorDetails = false,
        bool $logErrors = true,
        bool $logErrorDetails = true,
        ?LoggerInterface $logger = null,
    ) : self {
        $htmlMiddleware = $this->container->get(HtmlExceptionMiddleware::class)->withErrorDetails($displayErrorDetails);
        $jsonMiddleware = $this->container->get(JsonExceptionMiddleware::class)
            ->withErrorDetails($displayErrorDetails)
            ->withHtmlFallback();

        $middleware = [ErrorExceptionMiddleware::class, $htmlMiddleware, $jsonMiddleware];

        if ($logErrors) {
            $loggingMiddleware = $this->container
                ->get(ExceptionLoggingMiddleware::class)
                ->withLogErrorDetails($logErrorDetails);

            if ($logger) {
                $loggingMiddleware = $loggingMiddleware->withLogger($logger);
            }

            // Add logging middleware as the innermost error middleware (closest to handler)
            // so it logs before the rendering middleware
            $middleware[] = $loggingMiddleware;
        }

        foreach ($middleware as $entry) {
            $this->add($entry);
        }
        $this->errorMiddlewareRegistered = true;

        return $this;
    }

    /**
     * Add a new middleware to the application's middleware stack.
     */
    public function addMiddleware(MiddlewareInterface $middleware) : self
    {
        $this->router->addMiddleware($middleware);

        return $this;
    }

    /**
     * Add routing middleware.
     *
     * @return self
     */
    public function addRoutingMiddleware() : self
    {
        return $this
            ->add(RoutingMiddleware::class)
            ->add(EndpointMiddleware::class);
    }

    /**
     * Get the base path used for routing.
     */
    public function getBasePath() : string
    {
        return $this->router->getBasePath() ?? '';
    }

    /**
     * Get the dependency injection container.
     */
    public function getContainer() : ContainerInterface
    {
        return $this->container;
    }

    /**
     * Enable or disable automatic default middleware registration.
     *
     * When enabled, AppFactory::create() automatically registers error handling
     * and routing middleware so routes work without manual middleware setup.
     *
     * @param bool $enable Whether to enable automatic defaults
     *
     * @return self
     */
    public function withDefaults(bool $enable = true) : self
    {
        $this->defaultsEnabled = $enable;

        return $this;
    }

    /**
     * Define a route group with a common URI prefix and a set of routes or middleware.
     *
     * @param string $path The URI pattern prefix for the group
     * @param callable $handler The group handler which defines routes or middleware
     *
     * @return RouteGroup The newly created route group instance
     */
    public function group(string $path, callable $handler) : RouteGroup
    {
        return $this->router->group($path, $handler);
    }

    /**
     * Handle an incoming HTTP request.
     *
     * This method processes the request through the application's middleware stack and router,
     * returning the resulting HTTP response.
     */
    public function handle(ServerRequestInterface $request) : ResponseInterface
    {
        $response = $this->handleRequest($request);
        if ($request->getMethod() === 'CONNECT' && $response->getStatusCode() >= 200 && $response->getStatusCode() < 300) {
            return $response->withoutHeader('Content-Length')->withoutHeader('Transfer-Encoding');
        }

        return $response;
    }

    private function handleRequest(ServerRequestInterface $request) : ResponseInterface
    {
        if ($this->defaultsEnabled) {
            $pipeline = $this->buildEffectiveMiddleware();
            $pipelineRunner = $this->container->get(PipelineRunner::class);

            return $pipelineRunner->withPipeline($pipeline)->handle($request);
        }

        if ($this->requestHandler instanceof Router) {
            $pipeline = $this->requestHandler->getMiddleware();
            $this->validateRoutingConfiguration($pipeline);
            $this->validateExceptionHandlingOrder($pipeline);
        }

        if (strtoupper($request->getMethod()) === 'HEAD') {
            $streamFactory = $this->container->has(StreamFactoryInterface::class)
                ? $this->container->get(StreamFactoryInterface::class)
                : new StreamFactory();

            return (new HeadMethodMiddleware($streamFactory))->process($request, $this->requestHandler);
        }

        return $this->requestHandler->handle($request);
    }

    /**
     * Build the effective middleware pipeline in the correct order:
     * Head Method → Error Handling → Base Path → User Middleware → Routing → Endpoint.
     *
     * @return array<MiddlewareInterface|callable|string>
     */
    private function buildEffectiveMiddleware() : array
    {
        $existing = $this->router->getMiddleware();
        $effective = [];
        $usePointRouting = $this->requestHandler instanceof Router && (
            $this->requestHandler === $this->router
            || ($this->container->has(Router::class) && $this->requestHandler === $this->container->get(Router::class))
        );

        $useRegisteredRouting = $usePointRouting && $this->validateRoutingConfiguration($existing);

        // HeadMethodMiddleware must be outermost to strip body from both
        // successful responses and error responses
        $effective[] = HeadMethodMiddleware::class;

        if (!$this->errorMiddlewareRegistered) {
            $effective[] = ErrorExceptionMiddleware::class;
            $effective[] = HtmlExceptionMiddleware::class;
            // Resolve JSON inside the outer HTML middleware's error boundary.
            $effective[] = fn(ServerRequestInterface $request, RequestHandlerInterface $handler) : ResponseInterface =>
                $this->container->get(JsonExceptionMiddleware::class)->withHtmlFallback()->process($request, $handler);
            $effective[] = ExceptionLoggingMiddleware::class;
        }

        if ($usePointRouting && ! array_any(
            $existing,
            static fn($middleware) => $middleware === BasePathMiddleware::class || $middleware instanceof BasePathMiddleware
        )) {
            $effective[] = $this->container->has(BasePathMiddleware::class)
                ? BasePathMiddleware::class
                : new BasePathMiddleware($this->router);
        }

        foreach ($existing as $middleware) {
            if ($usePointRouting || ! $this->isRoutingOrEndpoint($middleware)) {
                $effective[] = $middleware;
            }
        }

        if (!$usePointRouting) {
            $effective[] = fn(ServerRequestInterface $request) : ResponseInterface => $this->requestHandler->handle($request);
        } elseif (! $useRegisteredRouting) {
            $effective[] = RoutingMiddleware::class;
            $effective[] = EndpointMiddleware::class;
        }

        $this->validateExceptionHandlingOrder($effective);

        return $effective;
    }

    /**
     * @param array<MiddlewareInterface|callable|string> $pipeline
     */
    private function validateRoutingConfiguration(array $pipeline) : bool
    {
        $routingPosition = null;
        $endpointPosition = null;

        foreach ($pipeline as $position => $entry) {
            if ($entry === RoutingMiddleware::class || $entry instanceof RoutingMiddleware) {
                if ($routingPosition !== null) {
                    throw new LogicException('RoutingMiddleware can only be registered once.');
                }
                $routingPosition = $position;
            }
            if ($entry === EndpointMiddleware::class || $entry instanceof EndpointMiddleware) {
                if ($endpointPosition !== null) {
                    throw new LogicException('EndpointMiddleware can only be registered once.');
                }
                $endpointPosition = $position;
            }
        }

        if ($routingPosition === null && $endpointPosition === null) {
            return false;
        }
        if ($routingPosition === null || $endpointPosition === null) {
            throw new LogicException('Manual routing requires both RoutingMiddleware and EndpointMiddleware.');
        }
        if ($routingPosition >= $endpointPosition) {
            throw new LogicException('RoutingMiddleware must precede EndpointMiddleware.');
        }

        return true;
    }

    private function isRoutingOrEndpoint(mixed $middleware) : bool
    {
        return $middleware === RoutingMiddleware::class
            || $middleware === EndpointMiddleware::class
            || $middleware instanceof RoutingMiddleware
            || $middleware instanceof EndpointMiddleware;
    }

    private function isExceptionHandlingMiddleware(mixed $middleware) : bool
    {
        $class = is_object($middleware) ? $middleware::class : (is_string($middleware) ? $middleware : null);

        return in_array($class, [
            HtmlExceptionMiddleware::class,
            JsonExceptionMiddleware::class,
            PlainTextExceptionMiddleware::class,
            XmlExceptionMiddleware::class,
        ], true);
    }

    private function isBodyParser(mixed $middleware) : bool
    {
        $class = is_object($middleware) ? $middleware::class : (is_string($middleware) ? $middleware : null);

        return in_array($class, [
            FormBodyParserMiddleware::class,
            JsonBodyParserMiddleware::class,
            XmlBodyParserMiddleware::class,
        ], true);
    }

    /**
     * @param array<MiddlewareInterface|callable|string> $pipeline
     */
    private function validateExceptionHandlingOrder(array $pipeline) : void
    {
        $seenBodyParser = false;
        foreach ($pipeline as $entry) {
            if ($this->isExceptionHandlingMiddleware($entry)) {
                if ($seenBodyParser) {
                    throw new LogicException('Body parsers must be registered after error-handling middleware.');
                }

                return;
            }

            $seenBodyParser = $seenBodyParser || $this->isBodyParser($entry);
        }
    }

    /**
     * Define a new route with the specified HTTP methods and URI pattern.
     *
     * @param array<string> $methods The HTTP methods the route should respond to
     * @param string $path The URI pattern for the route
     * @param callable|string $handler The route handler callable or controller method
     *
     * @return RouteInterface The newly created route instance
     */
    public function map(array $methods, string $path, callable|string $handler) : RouteInterface
    {
        return $this->router->map($methods, $path, $handler);
    }

    /**
     * Run the Point application.
     *
     * This method traverses the application's middleware stack, processes the incoming HTTP request,
     * and emits the resultant HTTP response to the client.
     * @param ?ServerRequestInterface $request
     */
    public function run(?ServerRequestInterface $request = null) : void
    {
        if (! $request) {
            $request = $this->serverRequestCreator->createServerRequestFromGlobals();
        }

        $this->emitter->emit($this->handle($request));
    }

    /**
     * Set the base path used for routing.
     *
     * @param string $basePath The url base path
     */
    public function setBasePath(string $basePath) : self
    {
        $this->router->setBasePath($basePath);

        return $this;
    }
}
