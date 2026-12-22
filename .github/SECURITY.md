# Security Policy

## Reporting a Vulnerability

Please do not open a public issue for security problems. Report them privately via [GitHub Security Advisories](https://github.com/rectorphp/rector/security/advisories/new).

## Running Rector on Untrusted Code

Rector is a development tool. It is not a sandbox, and it is not safe to run on code you do not trust.

To understand your project, Rector runs PHP code from it:

- the `rector.php` config
- the project `vendor/autoload.php`, including Composer `"files"` autoload entries
- files registered via `withBootstrapFiles()` and `withAutoloadPaths()`

Running Rector on a repository is the same as running that repository's code. The same is true for PHPStan, PHPUnit and other tools that load the project autoloader.

If you run Rector on untrusted code, e.g. pull requests from forks in CI, run it in an isolated environment: a container or a CI job without secrets or write access.

Reports that require running Rector on an untrusted repository are not treated as vulnerabilities.
