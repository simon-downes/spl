# 010 — Bug fixes: error page title, DSN password masking, unknown WebException status, PHPStan baseline

Status: planning
Branch: build-it/010-bugfixes-secrets-baseline (base: master @ 0a5b99b)
Worktree: /workspace/.git/build-it-worktrees/010-bugfixes-secrets-baseline

## Objective

Fix a set of small, agreed defects: the production error page leaks the exception class in
`<title>` and misspells its heading; a malformed `DB_DSN` puts the password in the exception
message (and PHP traces can show the raw URL); a `WebException` with an unlisted status code
escapes `App::handle()`; `Connection::quoteIdentifier()`'s docblock is wrong. Also remove the
PHPStan baseline and `phpstan-fix.php` by fixing the last 5 baselined errors in code. When
done, `composer check` passes with no baseline and the docs describe the new behaviour.

## Context

The user agreed the scope up front (no interview): six items — error page title/typo, DSN
password in errors + `#[\SensitiveParameter]`, unknown-status `WebException` falls back to 500
with the escaped message (status whitelist unchanged), `quoteIdentifier()` docblock, remove
`phpstan-fix.php` and the baseline by fixing its 5 errors, and docs. Out of scope:
X-Forwarded-For, router limitations, PHP language-feature refactors, anything else.

Codebase facts found during discovery:

- `src/error.php:53` prints `get_class($error)` in `<title>` in both modes; line 145 says
  "Internal Service Error". `tests/ErrorPageTest.php` renders the page per mode in a separate
  process (`define('SPL_DEBUG', ...)` then `require src/error.php`).
- `src/database/Connection.php:112` throws `Invalid database configuration: {$url}` when
  `Str::parseURL()` returns null, i.e. when `parse_url()` fails. Checked with PHP 8.4.28:
  `parse_url()` returns false for `mysql://user:p/ss@host/db`, `mysql://user:p#ss@host/db`,
  `mysql://u:p@host:abc/db`, `mysql://u:p@/db` and `mysql://root:secret/app` (no `@`), so
  realistic failing URLs carry the password with or without an `@`. Other messages in
  `makeDSN()` (`No database name specified`, `No database host specified`, `Unknown database
  type specified: '<scheme>'`) and `Connection::insertId()` contain no URL parts except the
  scheme. `Str.php` throws nothing.
- `PDO::__construct()`'s `$password` already has `#[\SensitiveParameter]` (checked by
  reflection on 8.4.28); `Connection::reconnect()` passes user/pass to PDO separately, so the PDO
  DSN string has no password.
- `zend.exception_ignore_args` is `1` in this PHP CLI, so trace args only appear when it is `0`
  (PHP's built-in default and php.ini-development). SPL's own trace output (`Debug::getTrace()`,
  `error.php`) prints no args; PHP's `getTraceAsString()`/uncaught-exception output and
  third-party reporters do.
- `Response::fromThrowable()` (`src/web/Response.php:122`) uses a `WebException`'s code as the
  status; `setStatus()` throws `Exception("<code> is not a valid HTTP status code")` for codes
  not in `STATUSES`, and that throw happens inside `App::handle()`'s catch (`src/web/App.php:62`).
- `Connection::quoteIdentifier()` (`Connection.php:533-559`) documents MySQL/SQLite backticks and
  SQL Server brackets, but the code uses backticks only for MySQL and `"` for everything else.
- `phpstan-baseline.neon` holds exactly 5 errors: `Config::$cache` type (Config.php:114),
  `Debug::getClassProperties()` ReflectionClass generic (Debug.php:344), `max()` non-empty-array
  (Debug.php:269), `substr()` offset `int|false` (Debug.php:250), `call_user_func` given
  `callable|object` (App.php:101). `phpstan-fix.php` and the `phpstan-fix`/`phpstan-baseline`
  composer scripts are its only other users; CONTRIBUTING.md documents them.
- `AGENTS.md` "Known limitations" lists the unknown-status WebException and the DSN password
  message; `AGENTS.md:61-62` and `README.md:88` describe the class name in the title;
  `README.md:261` says the malformed-DSN error has the password.

Conventions: CONTRIBUTING.md and AGENTS.md (PHP ^8.4, `declare(strict_types=1)`, PER-CS2.0
same-line braces, PHPStan level 8 + strict rules, no new ignores, tests mirror src/ under
`spl\tests\`, final TestCase classes, no `SPL::init()`/`SPL_ROOT`/`SPL_DEBUG` in the main test
process). Bug fixes are test-first.

## Baseline

- Check commands: `composer check` (= `composer cs-check`, `composer phpstan`, `composer test`)
- Setup: `composer install` in the worktree; no untracked config copied
- Setup leftovers: none (`vendor/`, `.php-cs-fixer.cache` and `.phpunit.cache` are gitignored;
  `git status --short` is empty)
- Failing before this work: none (`composer check`: cs 0, phpstan 0 with baseline, 404 tests OK)
- Not included: the user's untracked `prompts/` directory in /workspace (unrelated)
