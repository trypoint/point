# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.2.2] - Unreleased

### Fixed

- Route HTTP requests with an empty URI path to `/` while preserving special handling for OPTIONS and CONNECT.
- Keep the original controller instance for first-class method callables and `Closure::fromCallable()`.
- Remove conflicting `Content-Length` headers when `Transfer-Encoding` is present, both in middleware and at emission.
- Preserve explicit representation lengths and avoid guessing a length for 304 responses or empty HEAD responses.
- Strip both `Content-Length` and `Transfer-Encoding` from 1xx, 204 and successful CONNECT responses.

## [0.2.1] - 2026-12-19

### Security

- XML body parsing now rejects unsafe DTD declarations and unsupported encodings with HTTP 400 before SimpleXML runs. This addresses the default attribute expansion risk described in [GHSA-h797-3cr3-pc3x](https://github.com/slimphp/Slim/security/advisories/GHSA-h797-3cr3-pc3x), following [Slim PR #3505](https://github.com/slimphp/Slim/pull/3505). The default 1 MiB limit is unchanged.
- Benign DTDs remain supported, including documents with literal declaration markers in comments, processing instructions or CDATA.
- UTF-32 request bodies now consistently return HTTP 400, including documents without an encoding declaration or byte order mark.

### Fixed

- Correct `Point\App::VERSION` to report `0.2.1`. The v0.2.0 package incorrectly reported `0.1.2`.

## [0.2.0] - 2026-12-19

### Security

- **Behavior change:** JSON, XML and URL-encoded form parsers now reject bodies larger than 1 MiB (1,048,576 bytes) by default. Point's error middleware returns HTTP 413. Set `maxBodyBytes` to a larger positive byte count if needed. Explicit limits are unchanged. Passing `null` disables the parser limit. See [PR #22](https://github.com/trypoint/point/pull/22).

### Changed

- Allow Guzzle PSR-7 3.x alongside 2.x for development. Refresh locked dependencies, including FastRoute 1.4.0, without changing runtime constraints.
- Update GitHub Actions for checkout, Python setup and SARIF uploads. Include workflow files in Semgrep scans.

## [0.1.2] - 2026-12-11

### Added

- Add an optional `maxBodyBytes` limit to the JSON, XML and URL-encoded form parsers. Set it to `1_048_576` to enforce a 1 MiB limit. Oversized bodies return HTTP 413 through the error middleware.

### Fixed

- Normalize configured route base paths by removing trailing slashes.
- Suppress response body emission when `Content-Length` explicitly specifies zero.
- Return HTTP 400 for malformed percent escapes and URL-encoded form parsing warnings, including when PHP would otherwise truncate a form that exceeds `max_input_vars`.

- Preserve method override for consumed non-seekable request streams.
- Disable technical error details in HTTP responses from the Hello World and JSON API examples.

### Development

- Run tests and the no-dev installation check on PHP 8.4.27 exactly, retain PHP 8.5 coverage, and target PHP 8.4.27 in PHPStan.
- Enforce LF line endings for PHP files and add regression coverage for routing, response emission, parser limits and request isolation.
- Add weekly Dependabot updates for Composer and GitHub Actions, run Composer Audit and Semgrep, and publish Semgrep results to GitHub Code Scanning. Restrict CI workflow token permissions.

## [0.1.1] - 2026-12-01

### Fixed

- Reject effective middleware pipelines with entries after Point's terminal endpoint.
- Reject body parsers registered before error-handling middleware.
- Reject decoded control characters in incoming request paths.
- Keep the middleware continuation position stable across repeated handler calls.
- Reject incomplete or contradictory manual routing configurations explicitly.
- Append captured output at the end of seekable response streams regardless of their cursor position.

## [0.1.0]

### Fixed

- Preserve dynamic text in XML error responses and restore the libxml error setting when XML parsing exits.
- Keep malformed XML request bodies as HTTP 400 responses and preserve valid HTTP exception status codes in XML error output.

### Documentation

- Record the proposed Stable API compatibility policy, migration notes, deployment limitations and release acceptance gates.

## [0.1.0-rc.1] - 2026-11-27

### Fixed

- Detect the front-controller mount from SCRIPT_NAME in the default routing pipeline, including nested subdirectories.

### Documentation

- Record the RC.1 compatibility guarantee and deployment validation scope.
- Clarify automatic HTTP provider selection and reverse-proxy responsibilities.

## [0.1.0-beta.1] - 2026-11-27

### Fixed

- Remove Content-Length when emitting 204 responses and normalize an explicitly supplied length to zero on 205 responses.

### Documentation

- Record the proposed public API and extension contracts.
- Clarify the PHP minimum, deployment trust boundary, and FIFO parser registration and response creation in the JSON API example.

## [0.1.0-alpha.7] - 2026-11-27

### Fixed

- Honor an independently configured Router as the PSR-15 endpoint with automatic defaults enabled.
- Restore PHPUnit discovery of the globals request creator and emitter registration tests.

### Documentation

- Show explicit service definitions in SimpleContainer and optional autowiring with PHP-DI.

## [0.1.0-alpha.6] - 2026-11-23

### Fixed

- Restore PHPUnit discovery of 17 routing tests by moving five test classes into matching files.
- Honor a custom PSR-15 request handler as the endpoint under automatic defaults.
- Preserve automatic error handling and allow retry when explicit error middleware configuration fails.
- Restore plain FastRoute collector scope before propagating a nested Point group callback exception.

### Added

- Add five routing regression tests for duplicate-name precedence, custom route renaming, late registration after lookup, optional URL segments, and base-path URL generation.
- Add five architecture regression cases for built-in and custom handlers, renderer and logger failure recovery, and nested plain-collector group recovery.

### Documentation

- Document named-route lookup costs and defer caching because registration revisions cannot account for every route rename or custom collector change.

## [0.1.0-alpha.5] - 2026-11-20

### Fixed

- Include the active FastRoute group prefix in named URLs for application routes registered within a direct collector group.
- Restore the previous group prefix when a collector callback throws while retaining routes already registered.
- Report a registered service's missing dependency as a PSR-11 container failure and preserve the original exception.
- Suppress informational response bodies and omit Content-Length for HTTP 1xx responses.

### Documentation

- Clarify that `relativeUrlFor()` includes the configured base path.

## [0.1.0-alpha.4] - 2026-11-20

### Fixed

- Preserve route prefixes when registering through a retained group, including nested groups and routes registered after dispatch has started.
- Skip incomplete HTTP providers during automatic selection so a Nyholm PSR-7 installation without its server companion can fall back to a complete provider.

### Added

- Add a [Slim migration guide](docs/migration-from-slim.md) covering bootstrap, middleware order, routing, URL generation, containers, and HTTP factories.

## [0.1.0-alpha.3] - 2026-11-20

### Fixed

- Preserve valid HTTP exception statuses, use HTTP 500 for other exceptions, and keep exception details out of default error responses.
- Suppress HEAD bodies in default and explicit middleware stacks, include implicit HEAD in `Allow`, honor Accept quality values, and escape HTML error descriptions without double-escaping entities.
- Omit `Content-Length` on HTTP 204 and preserve buffered output containing only `0`.
- Preserve seekable response stream positions during empty-body detection and leave non-seekable bodies unread.
- Encode route parameters, reject encoded slashes before matching, and resolve renamed routes consistently when names collide.
- Honor routes registered after the first request, including registrations through FastRoute collector APIs.
- Resolve explicitly registered null services, cache null factory results, and accept numeric string service IDs in constructor definitions.
- Restore the public quick start and document the PHP minimum, URL generation, and middleware setup.

### Changed

- Check an internal revision before rebuilding the built-in FastRoute dispatcher. Warm dispatch no longer scans the route table for changes. At 10,000 static routes, median warm dispatch fell from 2.36 ms to 0.54 µs compared with the pre-fix Alpha.3 candidate on PHP 8.5.12.
- Require `^1.0.2` for both PSR-15 packages. The locked package versions are unchanged, including `psr/http-message` 2.0.

## [0.1.0-alpha.2] - 2026-11-20

### Added

#### Developer Experience
- Automatic default middleware bootstrap via `AppFactory::create()` — routes work without manual `addErrorMiddleware()` / `addRoutingMiddleware()` calls
- `App::withDefaults(bool $enable = true)` — opt-out/in for automatic default middleware (mutates instance, returns `$this`)
- `AppFactory::createFromContainer()` leaves defaults disabled (external PSR-11 containers untouched)
- No duplicate default middleware when user explicitly registers error or routing middleware

#### Testing
- Middleware pipeline regression tests (`tests/Unit/Routing/PipelineRunnerTest.php`): consecutive requests, nested middleware A→B→Endpoint, short-circuiting, exception propagation, direct instance reuse, multi-invocation handler
- Default bootstrap regression tests (`tests/Integration/DefaultBootstrapTest.php`): Hello World without manual middleware, custom middleware before routing, short-circuiting, consecutive requests, 404/405/500 responses, no duplicates, custom error handling, external PSR-11 containers, opt-out

### Changed
- PHP requirement: `>=8.4.27` (no upper limit)
- `AppFactory::create()` enables automatic defaults by default
- `HtmlExceptionMiddleware` defaults to `text/html` when media type cannot be detected (no longer re-throws on missing Accept header)

### Fixed
- HTTP 404/405/500 reliability fixes (content negotiation, Allow header, error rendering)
- PHPUnit test-suite cleanup: removed deprecated `ReflectionProperty::setAccessible()` call, fixed error-handler stack restoration in `ErrorExceptionMiddlewareTest`

### Security
- No known vulnerabilities
- Error details disabled by default in production

## [0.1.0-alpha.1] - 2026-11-19

### Added

#### Developer Experience
- Professional README with installation, quick start, and feature overview
- Comprehensive documentation in `docs/`:
  - Installation guide
  - Application lifecycle
  - Routing (parameters, groups, middleware, URL generation)
  - Middleware (built-in, custom, execution order)
  - Container (PSR-11, autowiring, PHP-DI integration)
  - Request & Response (PSR-7, body parsers, file uploads)
  - Error handling (content negotiation, HTTP exceptions, custom renderers)
  - Deployment (Apache, Nginx, Docker, base path)
  - Testing (unit, integration, PSR-7 compatibility)
- Example applications:
  - `examples/01-hello-world` - Basic routing and text responses
  - `examples/02-json-api` - JSON API with GET/POST/DELETE and validation
- GitHub Actions CI workflow (`.github/workflows/ci.yml`)
  - Matrix testing on PHP 8.4 and 8.5
  - Composer validation, PSR-4 autoload check
  - PHPUnit, PHPStan level 8, PHP-CS-Fixer
  - No-dev installation verification

#### Core Improvements (Phase 1 & 2)
- `SimpleContainer` - PSR-11 compatible DI container (no mandatory PHP-DI)
- Fixed HTTP status codes: 404, 405 (with Allow header), 500
- Content negotiation: empty Accept header defaults to HTML
- PSR-4 strict autoloading compliance
- Middleware pipeline: FIFO order, proper error middleware wrapping
- PHPStan level 8 clean
- PHP-CS-Fixer configured with PSR-12 + PHP 8.3 migration rules
- 153 tests passing (113 unit + 40 integration)
- 4 PSR-7 implementation integration test suites (Nyholm, Laminas, Guzzle, HttpSoft)

### Changed
- README rewritten for developer audience (was agent-focused)
- SECURITY.md updated with Point Framework contact
- Repository cleaned of temporary debugging scripts
- `.gitignore` updated for vendor, caches, and local files

### Fixed
- `ContainerResolver` handles static closures correctly
- `MethodOverrideMiddleware` accepts both `_method` and `_METHOD`
- `EndpointMiddleware` properly receives request after routing
- All integration tests pass with all 4 PSR-7 implementations

### Security
- No known vulnerabilities
- Error details disabled by default in production

## [0.0.1] - 2024-01-XX

### Added
- Initial Point Framework extraction from Slim 4
- Core routing, middleware, and DI container
- PSR-7/PSR-15/PSR-17/PSR-11 compliance
- FastRoute integration
- Multiple error renderers (HTML, JSON, XML, Plain Text)
