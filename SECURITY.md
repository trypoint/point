# Security Policy

### Supported Versions

| Version | Supported          |
|---------|--------------------|
| 0.2.x   | Supported starting with the release of v0.2.0 |
| 0.1.x   | Supported beginning with the v0.1.0 stable publication |

### Application and deployment boundaries

- Enforce request body limits at the server or trusted proxy before PHP receives the body, including for streamed requests. Choose limits appropriate to each endpoint.
- Starting with v0.2.0, the JSON, XML and URL-encoded form parsers enforce a default limit of 1 MiB (1,048,576 bytes). In v0.1.x, the default is unlimited. Since v0.1.2, you can set `maxBodyBytes` to a positive byte count. Use `maxBodyBytes: null` only when the server or proxy enforces an appropriate limit.
- Validate Host at the edge. Filter client Forwarded and X-Forwarded-* fields and set trusted values at the proxy. Restrict direct access to the backend. PSR-7 request creators may use forwarding fields to populate the URI. Use a configured or validated origin for sensitive absolute links.
- Read route parameters from the route match or handler arguments. Keep authenticated identity in a distinct application-owned attribute or context. RoutingArgumentsMiddleware can overwrite an existing request attribute with the same name.
- Treat ContainerResolver identifiers as trusted application configuration. Map any client-facing selection to an explicit allowlist of configured handlers.
- Validate JSON shape in the endpoint contract. The JSON parser attaches arrays and decoded objects as parsed body data. Valid top-level scalars leave the existing parsed body unchanged.
- Apply a request-body size limit at the trusted ingress before enabling XML parsing. Even small XML bodies can expand through DTD default attributes. Point checks [DTD declarations and encodings](docs/middleware.md#xml-request-bodies) before calling SimpleXML with `LIBXML_NONET` and, when available, `LIBXML_NO_XXE`. The checks also apply when the parser byte limit is disabled.

### Reporting a Vulnerability

To report a vulnerability, please send an email to [**security.point@madalinmariusstan.dev**](mailto:security.point@madalinmariusstan.dev).

We will acknowledge receipt within 48 hours and provide a timeline for a fix.
