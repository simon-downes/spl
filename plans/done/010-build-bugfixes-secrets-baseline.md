# 010 — Bug fixes: error page title, DSN password masking, unknown WebException status, PHPStan baseline

Status: done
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

## Decisions

| #   | Decision | Chosen | Rejected | Why | Source |
|-----|----------|--------|----------|-----|--------|
| D1  | Scope | The six agreed items; X-Forwarded-For, router limitations and language-feature refactors excluded | Fixing other issues found on the way | Agreed scope; others go to Follow-ups | user |
| D2  | Non-debug error page title | `Internal Server Error` (same text as the fixed heading); debug keeps the class name | Empty title; "Error" | Matches the 500 status line `error.php` already sends | user (generic title), self (text) |
| D3  | WebException status whitelist | Keep `Response::STATUSES` as is; unlisted codes fall back to 500 keeping the escaped message | Adding 418 etc. | Agreed | user |
| D4  | How to mask a password in a URL `parse_url()` rejects | Plain string scan, no parsing: userinfo starts after a leading `scheme://` or `//` (else at 0). If the string has an `@`, the password is from the first `:` in the userinfo to the **last** `@`; if there is no `@`, it is from the first `:` after the userinfo start to the end of the string. Replace it with `<password>`. No `:` (or the first `:` after the last `@`) means no password: unchanged | A regex on `//user:pass@` only; dropping the URL from the message; `Str::buildURL()` | Discovery showed `mysql://root:secret/app` (no `@`) also fails `parse_url()`, so an `@`-only regex leaks it; last `@` covers unencoded `@` in passwords; `buildURL()` needs parsed parts. Over-masking (e.g. a bad port with no `@` becomes `<password>`) only costs detail in an error message | self |
| D5  | Where the masking helper lives | `private static function maskPassword()` in `Connection` | Public `Str` method | One caller; no new public API to document or support | self |
| D6  | Which parameters get `#[\SensitiveParameter]` | `Connection::__construct($url)`, `Connection::makeDSN($url)`, `Connection::maskPassword($url)`, `Str::parseURL($url)`, `Str::buildURL($parts)`, and (after code review) `Env::parseValue($value)`/`Env::interpolate($value)`, which receive the raw `DB_DSN` line from `.env` | Also `parseURL($defaults)`; only the Connection methods | Every function that receives the raw URL or a password; `buildURL()` receives the decoded password; no caller passes secrets in `$defaults` | self |
| D7  | Test for redacted trace args | `#[RunInSeparateProcess]` test that sets `zend.exception_ignore_args=0`, triggers the bad-DSN exception and checks `getTrace()` args and `getTraceAsString()`; `Str` methods checked by reflection on the parameter attribute | Reflection only; behavioural test for `Str` | No exception can be thrown inside `parseURL()`/`buildURL()` with a URL argument, so their trace frames can't be produced; the Connection frames can | self |
| D8  | Where the unknown-status fallback lives | `Response::fromThrowable()` checks `static::STATUSES` | Catching inside `App::handle()` | `fromThrowable()` already chooses the status and owns `STATUSES`; any caller benefits | self |
| D9  | End-to-end test for the 418 fallback | A `tests/SPLTest.php` child-process fixture running `SPL::init()` + `App::handle()` with a routes file | `AppTest` `#[RunInSeparateProcess]` | A 5xx goes to `SPL::error()`, which exits; only the fixture runner survives an exit | self |
| D10 | `Config::$cache` type error | Widen the docblock to `array<int|string, mixed>` | Casting `$key` to string | `get()` accepts `int|string`; PHP turns numeric string keys into ints anyway, so the cast changes nothing but hides the real type | self |
| D11 | `Debug::getMeta()` `max()` error | `max([0, ...array_map('strlen', array_keys($meta))])` | Early return for empty `$meta` | Same width for every non-empty array (all callers); one expression | self |
| D12 | `Debug::getResource()` `substr()` error | `get_resource_id($resource)` in the `#%d` format | Checking `strpos() !== false` | Same output (`#<id>`) without string surgery | self |
| D13 | `App::dispatch()` `call_user_func` error | `is_callable()` guard after instantiating a class handler, throwing `UnexpectedValueException('Route handler for <METHOD> <path> is not callable; ...')` | `@var` cast or `assert()` | Still a 500 through `SPL::error()` as before (was a `TypeError` from `call_user_func`), with a clearer logged message; `UnexpectedValueException` is what `toResponse()` already throws for a bad handler result | self |
| D14 | `phpstan-baseline` composer script | Remove it with the baseline | Keep it | Nothing includes a baseline any more and CONTRIBUTING forbids baseline entries, so the script would only create an unused file | self |
| D15 | Where doc updates go | With the milestone that changes the behaviour | One docs milestone at the end | Each milestone is a complete slice; no stale-docs window between commits | self |

## Requirements

- MUST show `Internal Server Error` as the `<title>` and `<h1>` of the error page when
  `SPL_DEBUG` is false, with no exception class name; with `SPL_DEBUG` true the title and
  heading stay the exception class.
  - AC: `tests/ErrorPageTest.php`: production page contains `<title>Internal Server Error</title>`
    and `<h1>Internal Server Error</h1>` and not `ErrorException`; debug page contains
    `<title>ErrorException</title>`.
- MUST mask the password in the `Invalid database configuration: <url>` message per D4.
  - AC: `tests/database/ConnectionTest.php` data provider, exact messages:
    `mysql://user:p/ss@host/db` → `mysql://user:<password>@host/db`;
    `mysql://user:p#ss@host/db` → `mysql://user:<password>@host/db`;
    `mysql://u:p@host:abc/db` → `mysql://u:<password>@host:abc/db`;
    `mysql://u:p@/db` → `mysql://u:<password>@/db`;
    `mysql://root:secret/app` → `mysql://root:<password>`;
    `mysql://user@host:abc/db` and `sqlite:////abs/path.db` unchanged.
- MUST NOT put the URL's password in any other exception or log message in `src/database/` or
  `src/Str.php`.
  - AC: `rg -n 'throw new|Log::' src/database src/Str.php` lists only `Invalid database
    configuration` (masked), `No database name specified`, `No database host specified`,
    `Unknown database type specified: '<scheme>'` and `Failed to retrieve last insert ID`.
- MUST redact the raw URL in PHP trace args for `Connection::__construct()`,
  `Connection::makeDSN()`, the masking helper, `Str::parseURL()` and `Str::buildURL()` (D6).
  - AC: with `zend.exception_ignore_args=0`, the bad-DSN exception's `getTrace()` frames for
    `Connection->makeDSN` and `Connection->__construct` have a `SensitiveParameterValue` as
    `args[0]` and `getTraceAsString()` contains neither `p/ss` nor `user:p`; reflection shows
    `#[\SensitiveParameter]` on `Str::parseURL()`'s `$url` and `Str::buildURL()`'s `$parts`.
- MUST turn a `WebException` whose code isn't in `Response::STATUSES` into a 500 response with
  the escaped message, and `App::handle()` MUST report the original exception through
  `SPL::error()` instead of throwing from its catch block.
  - AC: `tests/web/ResponseTest.php`: `fromThrowable(new WebException('<b>teapot</b>', 418))`
    has status `['code' => 500, 'message' => 'Internal Server Error']` and body
    `<h1>&lt;b&gt;teapot&lt;/b&gt;</h1>`.
  - AC: `tests/SPLTest.php` fixture: `App::handle()` on a route that throws that exception exits
    1 with `spl\web\WebException {` and `teapot` on stderr and no `is not a valid HTTP status code`.
- MUST make the `Connection::quoteIdentifier()` docblock match the code without changing code.
  - AC: docblock lists backticks for MySQL and `"identifier"` for PostgreSQL, SQLite and SQL
    Server (noting pdo_sqlsrv's default QUOTED_IDENTIFIER); `git diff` of the method touches only
    comment lines.
- MUST pass `composer phpstan` with 0 errors and no baseline: `phpstan-baseline.neon`,
  `phpstan-fix.php` and the `phpstan-baseline`/`phpstan-fix` scripts removed, the baseline
  include removed from `phpstan.neon`, no other PHPStan setting changed, no new ignores.
  - AC: `composer phpstan` prints `[OK] No errors`; `git diff master -- phpstan.neon` removes only
    the include and its comment; `rg -n 'phpstan-ignore' src` lists the same 3 lines as master
    (DB.php, util/Debug.php, web/Response.php);
    `composer validate` passes.
- MUST keep the behaviour of the code changed for PHPStan, covered by tests.
  - AC: existing tests pass; new `DebugTest` stream-resource test (`resource(#<id>; stream) {`
    with the id from `(int) $fh`) and new `AppTest` test: a non-invokable class handler
    (`stdClass`) throws `UnexpectedValueException` naming `GET /x`, which `fromThrowable()` turns
    into a 500.
- MUST update the docs for every behaviour changed here and remove the fixed Known limitations,
  keeping the rest.
  - AC: `rg -n 'Internal Service|class name, as|still in the page title|phpstan-fix|phpstan-baseline|so does the error|unknown status code \(e.g. 418\) gives|Invalid database configuration: <url>. error includes' README.md AGENTS.md CONTRIBUTING.md`
    finds nothing; AGENTS.md Known limitations keeps the 405/HEAD line; the X-Forwarded-For
    note (AGENTS.md `getSourceIP()`) is unchanged.
- MUST pass `composer check`.
  - AC: `composer check` exits 0.

Out of scope: X-Forwarded-For trust, router limitations (405 `Allow`, HEAD 5xx body), PHP
language-feature refactors, `getDSN()`/`getInfo()` returning the password (documented), other
non-4xx WebException codes, any other change.

## Design

### Overview

Four independent fixes plus a tooling cleanup, each with its tests and docs: error page text in
`src/error.php`; password masking and `#[\SensitiveParameter]` in `Connection` and `Str`; a status
fallback in `Response::fromThrowable()`; type-level fixes in `Config`, `Debug` and `App` so the
baseline can go.

### Code structure

- `src/error.php`: lines 53 and 145 only.
- `src/database/Connection.php`: new `private static function maskPassword(#[\SensitiveParameter] string $url): string`
  next to `makeDSN()`; attributes on `__construct()`/`makeDSN()`; quoteIdentifier docblock.
- `src/Str.php`: attributes on `parseURL()` `$url` and `buildURL()` `$parts`.
- `src/web/Response.php`: `fromThrowable()` falls back to 500.
- `src/util/Config.php`, `src/util/Debug.php`, `src/web/App.php`: D10–D13.
- Tests follow the existing files: `tests/ErrorPageTest.php` (render per mode),
  `tests/database/ConnectionTest.php` (data providers, `#[RunInSeparateProcess]`),
  `tests/StrTest.php`, `tests/web/ResponseTest.php`, `tests/SPLTest.php` (`runFixture()`),
  `tests/util/DebugTest.php`, `tests/web/AppTest.php` (`TestableApp`).

### Non-functional

- Secrets: the password never appears in the masked message (mechanism D4) or in PHP trace args
  (`SensitiveParameterValue`, D6). `getDSN()`/`getInfo()` still return it by design (documented).

## Milestones

### [x] M1 — Generic error page title and heading

- **Approach:** In `tests/ErrorPageTest.php` change `testProductionPageHidesExceptionData` to
  assert `<title>Internal Server Error</title>`, `<h1>Internal Server Error</h1>` and no
  `ErrorException`; add a debug assertion for `<title>ErrorException</title>`. See them fail,
  then in `src/error.php` use `SPL_DEBUG ? $h($err['name']) : 'Internal Server Error'` for the
  title and fix the heading text. Docs: README.md:88 and AGENTS.md:61-62.
- **Test seam:** rendering `src/error.php` with `SPL_DEBUG` defined (separate process).
- **Deliverable:** production page shows no class name; heading spelled right.
- **Verify:** `composer test -- --filter ErrorPageTest` fails before the fix and passes after;
  `composer check` exits 0.
- **Outcome:** `src/error.php` title is `Internal Server Error` outside debug and the heading typo
  is fixed; README.md:88 and AGENTS.md:61-63 updated. Before the fix
  `testProductionPageHidesExceptionData` failed (`Internal Service Error`, no
  `<title>Internal Server Error</title>`); after: ErrorPageTest 4 tests OK, `composer check` exit 0
  (405 tests).

### [x] M2 — Mask DSN passwords in errors and traces

- **Approach:** Tests first in `tests/database/ConnectionTest.php`: data provider of D4 cases
  through `new Connection($url)` (makeDSN throws before any connection) asserting the exact
  message and that the secret is absent; a `#[RunInSeparateProcess]` test that does
  `ini_set('zend.exception_ignore_args', '0')`, catches the exception for
  `mysql://user:p/ss@host/db` and checks the `Connection->makeDSN` and `Connection->__construct`
  frames and `getTraceAsString()`. In `tests/StrTest.php`, a reflection test for the two `Str`
  attributes. See them fail. Then add `maskPassword()` (D4) and the attributes (D6). Audit with
  `rg -n 'throw new|Log::' src/database src/Str.php`. Docs: README.md:261, AGENTS.md:174 area,
  remove AGENTS.md Known limitations line 440.
- **Test seam:** `new Connection($url)` exception message and trace; `ReflectionParameter`
  attributes for `Str`.
- **Edge cases:** no `@` → mask to end; `@` but no `:` in userinfo → unchanged; unencoded `@`
  in password → last `@` ends it; no `scheme://` → userinfo starts at 0.
- **Deliverable:** a malformed DSN reports `mysql://user:<password>@host/db`; trace args redacted.
- **Verify:** `composer test -- --filter 'ConnectionTest|StrTest'` fails before and passes after;
  `composer check` exits 0.
- **Outcome:** `Connection::maskPassword()` (private static, D4) masks the message;
  `#[\SensitiveParameter]` on `Connection::__construct/makeDSN/maskPassword` `$url`,
  `Str::parseURL` `$url`, `Str::buildURL` `$parts`. Before the fix 8 new cases failed (5 message
  cases, the trace test "a string is an instance of SensitiveParameterValue", 2 reflection
  cases); the 2 "unchanged" cases passed. The `p@s/s` case was dropped from the provider because
  `parse_url()` accepts it (host `s`); an unencoded `@` is covered by `mysql://u:p@ss@host:abc/db`.
  After: ConnectionTest+StrTest 96 tests OK; `composer check` exit 0 (415 tests). Audit:
  `rg -n 'throw new|Log::' src/database src/Str.php` lists only the 5 messages in the AC.
  Docs: README.md:261, AGENTS.md DB section, Known limitations DSN line removed.

### [x] M3 — Unknown-status WebException falls back to 500

- **Approach:** Tests first: `tests/web/ResponseTest.php` 418 case; `tests/SPLTest.php` fixture
  that writes `config/routes.php` into the temp root (`'GET:/teapot' => fn() => throw new
  WebException('teapot', 418)`) and runs `SPL::init(__DIR__); spl\web\App::handle(new
  spl\web\Request('GET', 'localhost', '/teapot'));`. See them fail. Then in
  `Response::fromThrowable()` set `$code = 500` when `!isset(static::STATUSES[$code])`; update its
  docblock. Docs: AGENTS.md:290-292 (App) and remove Known limitations line 439.
- **Test seam:** `Response::fromThrowable()`; the fixture's exit code and stderr.
- **Deliverable:** a 418 WebException gives a 500 and logs the WebException itself.
- **Verify:** `composer test -- --filter 'ResponseTest|SPLTest'` fails before and passes after;
  `composer check` exits 0.
- **Outcome:** `Response::fromThrowable()` uses 500 for a code not in `STATUSES`. Before the fix
  the ResponseTest case threw `Exception: 418 is not a valid HTTP status code` and the SPLTest
  fixture logged that Exception (from `Response->setStatus()` via `App::handle()`'s catch)
  instead of the WebException. The fixture calls `\spl\web\App` fully qualified because the
  fixture's `use spl\SPL` makes `spl\web\App` resolve to `spl\SPL\web\App`. After:
  ResponseTest+SPLTest 64 tests OK; `composer check` exit 0 (417 tests). Docs: AGENTS.md App
  section; Known limitations 418 line removed.

### [x] M4 — Remove the PHPStan baseline and fix quoteIdentifier docs

- **Approach:** Add the two behaviour tests (DebugTest stream resource; AppTest non-invokable
  class handler) and run them against the current code (stream passes; handler fails with
  `TypeError`). Fix D10–D13. Delete `phpstan-baseline.neon` and `phpstan-fix.php`, remove the
  include (and its comment) from `phpstan.neon` and both scripts from `composer.json` (D14).
  Fix the `quoteIdentifier()` docblock. Rewrite CONTRIBUTING.md's PHPStan section without the
  baseline and `phpstan-fix`.
- **Test seam:** `Debug::toString()` on a stream; `TestableApp::dispatchRequest()`; `composer phpstan`.
- **Deliverable:** `composer phpstan` reports no errors with no baseline.
- **Verify:** `composer phpstan` `[OK] No errors`; `composer validate`; `composer check` exits 0;
  `rg -n 'phpstan-fix|phpstan-baseline' --glob '!plans/**' .` finds nothing.
- **Outcome:** D10–D13 applied; `phpstan-baseline.neon` and `phpstan-fix.php` deleted; include and
  both scripts removed; quoteIdentifier docblock now says MySQL backticks, `"identifier"` for
  PostgreSQL/SQLite/SQL Server; CONTRIBUTING PHPStan section rewritten. Before the fixes the new
  stream test passed (it guards the refactor) and the non-invokable handler test failed with
  `TypeError: call_user_func(): Argument #1 ($callback) must be a valid callback`. After:
  `composer validate` valid; `composer phpstan` `[OK] No errors`; `composer check` exit 0 (419
  tests); the rg finds nothing; `rg -n 'phpstan-ignore' src` lists the same 3 lines;
  `git diff master -- phpstan.neon` removes only the include and its comment.

## Deviations

- Review: `Env::parseValue()`/`Env::interpolate()` also get `#[\SensitiveParameter]` (D6), with a
  `tests/util/EnvTest.php` trace test, because the risk pass found they carry the raw `DB_DSN`
  value in trace args when a `${VAR}` reference is undefined. Stays within item 2 ("any other
  function in the DSN path"); AGENTS.md DB bullet mentions it.

## Risks

- D4 can over-mask (a bad port in a URL without `@` shows as `<password>`), and a password in a
  URL that has no `:` at all (e.g. a typo using `;`) can't be recognised. Accepted: it only
  affects an error message for a URL PHP can't parse.
- A URL with no scheme (`root:secret@host/db`) parses with `root` as the scheme, so `Unknown
  database type specified: 'root'` shows the username (never the password). Accepted: usernames
  aren't secret and the message is needed to diagnose the URL.
- `getDSN()`/`getInfo()` return the password (documented), and `d()`/`dd()` of a `Connection` or
  the `DB` facade's connection prints `dsn->pass` (Debug dumps all properties by reflection). Out
  of scope; listed in Follow-ups.

## Review

- Plan review: 1 pass, done by the orchestrator as a separate deliberate pass against
  references/PLAN-REVIEW.md (no reviewer subagent available in this session). Findings:
  ⚠️ R7 AC `rg -c 'phpstan-ignore' src` gives per-file counts, not "3": fixed to list the 3 lines.
  ℹ️ the `Unknown database type` message can show a username for a scheme-less URL: added to
  Risks. ℹ️ M4 bundles the quoteIdentifier docblock with the baseline work: kept, both are
  no-behaviour-change cleanups and the docblock has no test seam. ❓ does `mysql://user@host:abc/db`
  reach the message? Checked: `parse_url()` returns false, so the "unchanged" AC is reachable.
  No ❌, so no second pass.
- Code review: general and risk roles, run by the orchestrator as two separate deliberate passes
  over `git diff 0a5b99b...HEAD` against references/CODE-REVIEW.md (no reviewer subagent in this
  session). One round.
  - risk ⚠️ `src/util/Env.php` `parseValue()`/`interpolate()`: with `zend.exception_ignore_args=0`
    an undefined `${VAR}` in `DB_DSN=mysql://user:secret@${HOST}/app` puts the raw value in the
    trace args (`getTraceAsString()` shows `'mysql://user:se...'`). Agreed (DSN path, realistic
    config typo): fixed with `#[\SensitiveParameter]`; new EnvTest trace test failed first
    ("a string is an instance of SensitiveParameterValue") and passes.
  - risk ℹ️ `d()` of a Connection dumps `dsn->pass`: agreed but out of scope (pre-existing,
    documented via getDSN/getInfo) → Follow-ups.
  - risk, checked with no finding: masked message reaches the log, CLI stderr and debug page
    (only via `getMessage()`); `Debug::getTrace()` and `error.php` print no args; `SPL::summary()`
    uses the message only; PDO's `$password` is already `#[\SensitiveParameter]` and the PDO DSN
    string has no password; `DB::__callStatic()` frames hold only method name/args; other
    `makeDSN()` messages carry no userinfo (username-only case under Risks); query-string options
    are never in a message.
  - general ℹ️ `makeDSN(($url))` → `makeDSN($url)` paren cleanup traced to no requirement:
    reverted.
  - general ℹ️ AGENTS.md doesn't say a non-invokable class handler gives a 500: rejected, that
    was already the behaviour (via `TypeError`) and "anything else is a 500" covers it.
  - Spec check: every MUST traced to code and a passing test (R1 ErrorPageTest; R2
    `testInvalidURLErrorMasksPassword`; R3 rg audit; R4 `testTraceArgumentsRedactTheURL`,
    `testURLParametersAreSensitive`; R5 ResponseTest + SPLTest fixture; R6 comment-only diff; R7
    `composer phpstan`; R8 DebugTest/AppTest; R9 docs rg finds nothing; R10 `composer check`).
  - Browser evidence: production-mode app under `php -S 127.0.0.1:8400` with a malformed
    `DB_DSN`: `/db` returns 500 with `<title>Internal Server Error</title>` and
    `<h1>Internal Server Error</h1>`; the log has `mysql://user:<password>@localhost/app` and no
    `p/ss`; `/teapot` (418 WebException) returns 500 and logs the WebException (code 418).
- Merge risk: Low: changes are narrow (an error-page string, a message mask, a status fallback,
  type-only fixes) and each failure path is no worse than before (an unrecognised password stays
  unmasked as it was; a non-callable handler is still a 500), all covered by tests.

## Outcome

All four milestones delivered as planned plus the Env review fix. `composer check`: cs 0 files,
PHPStan `[OK] No errors` with no baseline, PHPUnit 420 tests OK. Not verified: masking against
real MySQL/PostgreSQL/SQL Server servers (no drivers or servers here; the masked message is thrown
before any connection, so none is needed); SQL Server's QUOTED_IDENTIFIER default is taken from
the pdo_sqlsrv docs, not run.

PR: https://github.com/simon-downes/spl/pull/11
CI: none (the repository has no CI checks)

## Follow-ups

- `Debug` dumps every property by reflection, so `d($connection)` shows `dsn->pass`; consider
  redacting `pass`/`password` properties or keeping the password out of `$dsn`.
- `Response::fromThrowable()` uses any listed code from a `WebException`, including 2xx/3xx (e.g.
  `new WebException('x', 200)` gives a 200); consider restricting it to 4xx/5xx.
- `App` treats every string handler as a class name, so a function-name callable string
  (`'strtoupper'`) fails with "Class not found".
- `src/error.php` lacks `declare(strict_types=1)` and has a commented-out `$names` block that is
  unused.
- `Response::fromThrowable()` has a `TOOD` typo in its comment.
