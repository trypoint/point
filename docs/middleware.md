# Middleware

## Overview

Middleware in Point follows **PSR-15** (`MiddlewareInterface`) and executes in **FIFO order** (first added = outermost, wraps the next middleware).

JSON, XML and URL-encoded form parsers limit request bodies to 1 MiB by default. Pass a positive byte limit as `maxBodyBytes` to override the default. Passing `maxBodyBytes: null` delegates the size limit entirely to the server or proxy. Oversized bodies produce HTTP 413. Invalid JSON, malformed percent escapes and form parsing warnings produce HTTP 400 when the parsers run inside the error middleware. Configure a corresponding request-body limit at the server or proxy to reject oversized bodies before PHP receives them.

### XML request bodies

`XmlBodyParserMiddleware` checks the byte limit first. DTD declarations of entities (`<!ENTITY`) or attribute lists (`<!ATTLIST`) raise `HttpBadRequestException` (HTTP 400) before SimpleXML runs. An element-only DTD such as `<!DOCTYPE r [<!ELEMENT r EMPTY>]><r/>` remains valid.

The guard skips comments, processing instructions and quoted identifiers before the root element. Literal declaration markers in CDATA remain ordinary text. For example, `<!DOCTYPE r [<!ELEMENT r (#PCDATA)>]><r><![CDATA[<!ENTITY]]></r>` yields a `SimpleXMLElement` whose text is `<!ENTITY`. SimpleXML receives the original bytes and validates the XML syntax.

Use UTF-8 by default. The XML declaration may specify UTF-8, UTF-16 (including LE and BE), US-ASCII, ISO-8859 variants, Windows-1250 through 1258, Windows-874/932/936/949/950, KOI8-R/U, Shift_JIS, EUC-JP/KR, GB2312, GBK, GB18030 or Big5. If the installed libxml cannot decode an allowed encoding, the request returns HTTP 400.

Point rejects UTF-32LE and UTF-32BE before parsing, with or without a byte order mark, XML declaration or DTD. Unsupported declarations such as UTF-7 and unrecognizable markup such as EBCDIC also produce HTTP 400.

## Creating Middleware

```php
<?php

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

class TimingMiddleware implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $start = microtime(true);
        
        // Before: can modify request
        $request = $request->withAttribute('startTime', $start);
        
        $response = $handler->handle($request);
        
        // After: can modify response
        $duration = microtime(true) - $start;
        return $response->withHeader('X-Response-Time', (string)$duration);
    }
}
```

## Adding Middleware

```php
// Global middleware (every request)
$app->add(new TimingMiddleware());
// Alternatively, register TimingMiddleware::class in the container and add it by ID.

// Route-specific middleware
$app->get('/admin', $handler)->add($authMiddleware);

// Group middleware
$app->group('/api', function ($group) use ($rateLimitMiddleware, $handler) {
    $group->add($rateLimitMiddleware);
    $group->get('/users', $handler);
});
```

## Execution Order

```
Request → Middleware 1 (outermost)
            → Middleware 2
                → Middleware 3 (innermost)
                    → Route Handler
                ← Middleware 3
            ← Middleware 2
        ← Middleware 1
Response
```

**First added = outermost = executes first on request, last on response.**

## Built-in Middleware

### Error Handling

| Middleware | Purpose |
|------------|---------|
| `ErrorExceptionMiddleware` | Converts PHP errors to `ErrorException` |
| `HtmlExceptionMiddleware` | Renders HTML error pages |
| `JsonExceptionMiddleware` | Renders JSON error responses |
| `XmlExceptionMiddleware` | Renders XML error responses |
| `PlainTextExceptionMiddleware` | Renders plain text errors |
| `ExceptionLoggingMiddleware` | Logs exceptions via PSR-3 |

```php
// Configure the error stack explicitly, before routing.
$app->addErrorMiddleware(
    displayErrorDetails: true,  // Show details in response
    logErrors: true,            // Log to logger
    logErrorDetails: true,      // Include stack traces in logs
    logger: $customLogger       // Optional custom PSR-3 logger
);
```

`addErrorMiddleware()` appends its entries at the call site in FIFO order: PHP error conversion, HTML renderer, JSON renderer, then optional exception logging. The logger runs closest to the downstream handler and logs an exception before a renderer converts it to a response. With automatic defaults enabled, this explicit stack replaces the automatic error stack. Register it before middleware whose exceptions it should handle. If Point detects one of its built-in body parsers before the first built-in HTTP error renderer in the same pipeline, it throws `LogicException`.

### Routing

| Middleware | Purpose |
|------------|---------|
| `RoutingMiddleware` | Resolves route, adds `RouteMatch` to request |
| `EndpointMiddleware` | Executes matched route handler |

Register global middleware before `addRoutingMiddleware()` when using that helper. Point throws `LogicException` if its effective pipeline contains entries after `EndpointMiddleware`. To authorize a matched route, attach middleware to that route or its group, or register the routing and endpoint middleware individually with authorization between them. An explicit Point routing pipeline must contain exactly one routing middleware before exactly one terminal endpoint.

```php
// AppFactory::create() installs routing automatically.
// With defaults disabled, add routing after your other middleware:
$app->addRoutingMiddleware();
```

### HTTP Utilities

| Middleware | Purpose |
|------------|---------|
| `HeadMethodMiddleware` | Removes body for HEAD requests |
| `MethodOverrideMiddleware` | Allows `_method` / `X-Http-Method-Override` |
| `ContentLengthMiddleware` | Sets Content-Length when the representation size is known and the response permits it |
| `OutputBufferingMiddleware` | Captures PHP output and can append it to the response body |
| `ResponseFactoryMiddleware` | Short-circuits the pipeline with an empty response |
| `BasePathMiddleware` | Detects the front controller directory when no base path is configured |

Both `ContentLengthMiddleware` and the default response emitter remove `Content-Length` and `Transfer-Encoding` from informational (1xx) and 204 responses. For other responses, `Transfer-Encoding` takes precedence over `Content-Length`.

For successful CONNECT requests (2xx), `App::handle()` and `ContentLengthMiddleware` remove both headers. This also applies when using `App::run()` without the middleware. A standalone emitter receives only the response, so callers using it directly must enforce the CONNECT rule before emission. Failed CONNECT requests follow the usual response framing rules.

For HEAD, the middleware can use the size of a non-empty GET body before Point removes it. If the handler skips rendering, set the length explicitly only when the corresponding GET size is known. For HTTP 304, Point preserves an explicit length but never infers it from the response body. It must match the size of the corresponding HTTP 200 response.

In `APPEND` mode, captured output is written at the end of a writable, seekable body. Writable, non-seekable bodies receive output at their current position. If the response sets `Content-Length`, calculate it after buffering has updated the body.

```php
// Optional global middleware. HEAD suppression is already built into App.
$app->add(\Point\Middleware\MethodOverrideMiddleware::class);
$app->add(\Point\Middleware\ContentLengthMiddleware::class);
$app->add(\Point\Middleware\OutputBufferingMiddleware::class);
// With default routing disabled, register BasePathMiddleware before routing to opt into detection.
```

### Body Parsers

```php
$app->add(new \Point\Middleware\JsonBodyParserMiddleware());
$app->add(new \Point\Middleware\XmlBodyParserMiddleware()); // Requires SimpleXML
$app->add(new \Point\Middleware\FormBodyParserMiddleware());
```

These parsers populate `$request->getParsedBody()` for their supported content types. If configuring the pipeline explicitly, register error middleware first so it can handle parser errors, then register parsers before `addRoutingMiddleware()` so matched handlers receive the parsed request.

## Middleware from Container

Any service registered in the container can be used as middleware:

```php
$container->set(MyMiddleware::class, function ($c) {
    return new MyMiddleware($c->get(OtherService::class));
});

$app->add(MyMiddleware::class); // Resolved with dependencies
```

## Accessing Route Information

Attach this middleware to a route or group so it runs after route matching.

```php
use Point\Routing\RouteMatch;

class MyMiddleware implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $routeMatch = $request->getAttribute(RouteMatch::class);
        
        if ($routeMatch && $routeMatch->isFound()) {
            $route = $routeMatch->getRoute();
            $routeName = $route->getName() ?? $route->getPattern();
            $arguments = $routeMatch->getArguments();
            
            // Add route info to response headers
            $response = $handler->handle($request);
            return $response->withHeader('X-Route', $routeName);
        }
        
        return $handler->handle($request);
    }
}
```

## Short-Circuiting

Return a response early without calling `$handler->handle()`:

```php
class AuthMiddleware implements MiddlewareInterface
{
    public function __construct(
        private \Psr\Http\Message\ResponseFactoryInterface $responses,
        private \Closure $isAuthenticated,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (! ($this->isAuthenticated)($request)) {
            $response = $this->responses->createResponse(401);
            $response->getBody()->write('{"error":"Unauthorized"}');
            return $response->withHeader('Content-Type', 'application/json');
        }
        
        return $handler->handle($request);
    }
}
```

## Error Handling in Middleware

```php
class SafeMiddleware implements MiddlewareInterface
{
    public function __construct(private \Psr\Http\Message\ResponseFactoryInterface $responses) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        try {
            return $handler->handle($request);
        } catch (\Throwable) {
            return $this->responses->createResponse(500);
        }
    }
}
```

**Note**: For framework-level error handling, use `addErrorMiddleware()` instead.

## Testing Middleware

```php
use HttpSoft\Message\ResponseFactory;
use HttpSoft\Message\ServerRequestFactory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

$middleware = new TimingMiddleware();

$request = (new ServerRequestFactory())->createServerRequest('GET', '/');
$handler = new class implements RequestHandlerInterface {
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return (new ResponseFactory())->createResponse(200);
    }
};

$response = $middleware->process($request, $handler);
// Assert on response
```

---

## Related Documentation

- [Application](application.md)
- [Routing](routing.md)
- [Error Handling](error-handling.md)
