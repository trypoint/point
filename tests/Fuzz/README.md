# Generative HTTP tests

Run `composer fuzz` for the quick profile or `composer fuzz:extended` for the weekly profile after installing development dependencies. Both use PHPUnit and PHP's seeded Mt19937 generator. The regular `composer test` suite remains separate.

| Suite | Quick | Extended | Properties |
| --- | ---: | ---: | --- |
| XML | 100 | 2,000 | SimpleXML values, namespaces, benign DTDs, CDATA, UTF-8, UTF-16 with iconv and libxml error mode |
| JSON | 250 | 5,000 | Nested values, scalar handling, Unicode, large integer flags and media types |
| HTTP | 250 | 5,000 | Accept preferences and response framing at the middleware and application boundaries |
| Routing | 250 | 5,000 | Named URL round trips, groups, optional arguments, base paths, route registration after dispatch, 404 and 405 |

Each parser case tests a valid body at its exact byte limit, a one-byte overflow, a malformed document and stream cursor restoration. The existing integration and XML security tests cover the default 1 MiB limit and XML guard regressions.

HttpSoft runs every case. Every 25th case also runs with Nyholm, Guzzle and Laminas request factories. The framing tests also vary the response factory. This gives 952 quick or 19,040 extended executions per PHP version including replays.

## Reproduction

The default local seed is 422. Use a decimal integer from 0 through 2147483647 without leading zeros. Each case derives its own generator from the suite name, seed and one-based iteration. Failures report the implementation, iteration, PHP version and seed. Match the original PHP, extension versions and Composer lockfile when reproducing a failure.

```powershell
$env:POINT_FUZZ_SEED = '20261231'
composer fuzz:extended
Remove-Item Env:POINT_FUZZ_SEED
```

To target a suite, run `php vendor/bin/phpunit --configuration phpunit.xml tests/Fuzz/RoutingFuzzTest.php` with the same seed. Set `POINT_FUZZ_EXTENDED=1` for extended runs directly through PHPUnit. Preserve confirmed failures as small regression tests in the regular suite.

The Fuzz Testing workflow runs the quick profile on PRs targeting main and pushes to main. It runs the extended profile every Tuesday at 05:17 UTC. Automatic runs use the GitHub run number as the seed. Manual runs accept a profile and seed. No external service or repository secret is needed by the tests.

The generated inputs exercise functional properties. The generator does not use code coverage feedback.
