# Remediation plan

[PR #18](https://github.com/trypoint/point/pull/18) implemented the optional XML byte limit, the method override stream guard and safer error response defaults in both examples. The [confirmed findings](BUG-REPORT.md) record the evidence and regression checks.

1. For deployments that enable XML parsing, select an ingress limit and configure the parser limit where appropriate. Keep the framework default compatible with existing applications. Treat any future default cap as a compatibility decision.
2. Run the [staging checks](TEST-COVERAGE-GAPS.md) against the actual ingress, PHP/libxml runtime, PSR-7 provider and authorization configuration. Record the deployment revision and results.
3. Keep Composer Audit and Semgrep running in CI. Audit the application lockfile separately because the consuming application resolves its own dependency set.
4. Route sensitive follow-up through the repository's [security policy](../../SECURITY.md). Record findings in public reports once they can be described safely.
