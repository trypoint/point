# Architecture review

The primary boundary is client → trusted ingress → PHP runtime and PSR-7 request creation → Point middleware → route handler. The response travels back through the middleware and emitter. Request paths, methods, headers and bodies are untrusted at entry. Server metadata and forwarding information require a defined ingress trust policy. Credentials or personal data carried by requests can also reach the application logger if detailed logging is enabled.

- [Routing and middleware](../../Point/Middleware/EndpointMiddleware.php) resolve the route and run group and route middleware before invoking its handler. [PipelineRunner](../../Point/Routing/PipelineRunner.php) keeps continuation state separate. The application supplies authentication, authorization, roles and object-level access policies.
- [Body parsers](../middleware.md) convert supported media types into PSR-7 parsed bodies. JSON, XML and URL-encoded forms support optional byte limits. Ingress controls how much data reaches PHP.
- [Application bootstrap](../../Point/Factory/AppFactory.php) supports the default container and external PSR-11 containers. Provider choice and deployment configuration affect the runtime behavior of streams, requests and logging.
- [Response emission](../../Point/Emitter/ResponseEmitter.php) is the HTTP output boundary. Error rendering and detailed logging have separate controls. Validate redaction with the logger and ingress used by the application.
