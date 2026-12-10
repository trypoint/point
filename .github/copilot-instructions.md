# Point — Copilot review instructions

- Preserve PHP >=8.4.27 and PHP 8.5 compatibility, PSR-7/11/15 contracts, PHPStan level 8, and public API compatibility.
- Review routing, middleware order and bypass, request/response handling, DI container, exceptions, input validation, authorization boundaries and unsafe defaults. Check applicable OWASP/CWE risks, header injection, path traversal, SSRF, XSS, unsafe deserialization, information disclosure and supply-chain risks.
- Prioritize actionable correctness and security issues over cosmetic changes. Distinguish confirmed defects from hypotheses; do not invent findings. Cite file/line, severity, confidence, preconditions, impact, remediation and regression tests.
- Run PHPUnit, PHPStan, Composer audit against the committed lockfile, and configured Semgrep checks where available. Never silently skip failures; report tool limitations.
- Preserve branch protection and security checks. Never expose credentials or publish actionable details of unpatched vulnerabilities; use private vulnerability reporting for sensitive findings.
- Keep changes narrowly scoped, add regression tests for fixes, and submit changes through pull requests.
