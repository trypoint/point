# Test coverage gaps

| Area | Evidence already available | Verification still needed |
| --- | --- | --- |
| XML and ingress limits | Local tests cover the parser limit and existing XML regressions. | On staging, verify rejection at ingress before PHP-FPM, including requests whose size is not declared in advance. Observe external-resource access on the deployed PHP/libxml combination. The existing loopback test does not observe connection attempts. |
| Routing and authorization | Tests cover base paths, middleware ordering and repeated continuation calls. | With the consumer application's roles and objects, verify denied requests stop before the handler and the proxy and application agree on the effective path and method. |
| Streams and providers | The regression test covers a consumed non-seekable body in method override. | Verify provider-specific handling with the PSR-7 implementation and runtime used on staging. |
| Error handling and logging | Both example configurations passed local response checks. | Verify that production-style errors omit internal details and that deployed logger output redacts sensitive fields. |
