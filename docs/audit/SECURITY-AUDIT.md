# SECURITY-AUDIT-01

## Scope and evidence

The manual review covered Point at [f6aef67](https://github.com/trypoint/point/commit/f6aef670111ed31a2d546c441708d71084ea86d6). The local audit checkout was 7cdb998, which added only the release changelog to that base. The reviewed package reported version 0.1.1 and required PHP 8.4.27 or later. The remediation shipped to main in [PR #18](https://github.com/trypoint/point/pull/18). This report is based on main at [ac430da](https://github.com/trypoint/point/commit/ac430dacc925712455de0fb8515d16e615492d33).

The audit inventoried 166 tracked files and traced framework bootstrap, dependency resolution, routing and middleware order, body parsing, error rendering, response emission, examples, Composer configuration and CI. The audit covered the framework and its sample applications. Application authorization and staging infrastructure were outside the executed tests.

## Verified results

| Verification | Result and scope |
| --- | --- |
| PHPUnit on PHP 8.4.27 | 315 tests and 773 assertions passed on the remediation checkout. The XML limit and consumed-stream regression tests failed on the earlier implementations. |
| PHPStan, targeted PHP-CS-Fixer, PHP lint and Composer validation | Passed locally. The style check covered the two changed middleware files and their tests. |
| Example error responses | Both example bootstraps returned HTTP 500 without the internal diagnostic in the local smoke check. |
| GitHub Actions on main | The post-merge [CI run](https://github.com/trypoint/point/actions/runs/48819792819) and [security audit](https://github.com/trypoint/point/actions/runs/48819792700) passed for PR #18, including Composer Audit and Semgrep. |

Three findings are recorded in the [bug report](BUG-REPORT.md). The XML size control is opt-in. The audit did not confirm XXE or an authorization bypass. CI and advisory results apply to the code, configuration and databases used in those runs.

- [Architecture review](ARCHITECTURE-REVIEW.md)
- [Test coverage gaps](TEST-COVERAGE-GAPS.md)
- [Remediation plan](REMEDIATION-PLAN.md)
