# Contributing to SPL (Simon's PHP/Prototyping Library)

How to work on the library itself. For using it, see [README.md](README.md) and [AGENTS.md](AGENTS.md).

## Development Setup

You need PHP 8.4+ with the curl, mbstring, pdo, pdo_sqlite and posix extensions, and Composer.

```bash
git clone https://github.com/simon-downes/spl.git
cd spl
composer install

# run everything: code style, PHPStan, tests (stops at the first failure)
composer check
```

`composer check` must pass before a change is merged.

## Continuous Integration

GitHub Actions (`.github/workflows/ci.yml`) runs on every pull request and every push to `master`, using the same composer scripts:

| Job | PHP | Runs |
|-----|-----|------|
| Checks | 8.4 | `composer validate --strict`, `composer install`, `composer audit`, `composer cs-check`, `composer phpstan` |
| Tests | 8.4, 8.5, 8.6 | `composer install` (the committed `composer.lock`), `composer test` |
| Tests, lowest dependencies | 8.4 | `COMPOSER_NO_BLOCKING=1 composer update --prefer-lowest --prefer-stable --no-audit`, `composer phpstan`, `composer test` |

To reproduce a job locally, run its commands in order (after the lowest-dependencies job, `git checkout composer.lock && composer install` restores the locked versions). `COMPOSER_NO_BLOCKING=1` lets Composer install the old versions that have security advisories, so the job tests the minimums `composer.json` declares; if it fails because a minimum is too old, raise that minimum. The test jobs set `error_reporting=-1` in php.ini, so the PHP processes the tests start also report deprecations; set it in your php.ini (`php --ini` shows where) to match.

Dependabot (`.github/dependabot.yml`) checks Composer packages and the workflow's actions monthly. Minor and patch updates arrive as one PR per ecosystem, majors as a PR each. Composer updates within the existing constraints only change `composer.lock`; action updates move both the pinned commit SHA and its version comment.

## Coding Standards

PHP-CS-Fixer checks `src/` and `tests/`. The configuration is in `.php-cs-fixer.dist.php`; highlights are:

- PER-CS2.0 as the base standard
- Opening braces on the same line for classes, functions and control structures
- `else`/`catch` on the next line
- Blank lines allowed
- PHPUnit assertions called statically: `self::assertSame()`, not `$this->assertSame()` (the only risky fixer enabled)

```bash
composer cs-check   # show what would change
composer cs-fix     # fix it
```

## Static Analysis with PHPStan

PHPStan analyses `src/` and `tests/` at level 8 with the strict rules, deprecation rules and PHPUnit extensions. The configuration is in `phpstan.neon`; highlights are:

- `SPL_ROOT`/`SPL_DEBUG` "constant not found", `new static()` and array value type errors are ignored
- `SPL_CLI` is treated as a runtime value
- These strict rules are turned off: `booleansInConditions`, `disallowedEmpty`, `disallowedLooseComparison` and `disallowedShortTernary`

There's no baseline: `src/` and `tests/` analyse with 0 errors. Fix new errors rather than hiding them: don't add `@phpstan-ignore` comments, `ignoreErrors` entries or a baseline.

```bash
composer phpstan   # analyse (0 errors expected)
```

## Testing

PHPUnit 13, configured in `phpunit.xml.dist`. A test run fails on any warning, notice, deprecation, risky test or stray output.

```bash
composer test                      # all tests
composer test -- --filter StrTest  # some of them
```

Conventions:

- `tests/` mirrors `src/` under the `spl\tests\` namespace (`src/util/Env.php` -> `tests/util/EnvTest.php`)
- Test classes are `final`, extend `PHPUnit\Framework\TestCase` and name methods `test*`
- Data providers use `#[DataProvider]` with `public static` provider methods
- Never call `SPL::init()` or define `SPL_ROOT`/`SPL_DEBUG` in the main test process, as the constants would leak into every later test; use `#[RunInSeparateProcess]` or a child-process fixture
- Environment tests use `SPL_TEST_*` variable names and clean them out of `$_ENV` in `tearDown()`
- Database tests use `new Connection('sqlite://localhost/:memory:')`
