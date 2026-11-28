# Contributing to SPL (Simon's PHP/Prototyping Library)

How to work on the library itself. For using it, see [README.md](README.md) and [AGENTS.md](AGENTS.md).

## Development Setup

You need PHP 8.4+ with the curl, mbstring, pdo and pdo_sqlite extensions, and Composer.

```bash
git clone https://github.com/simon-downes/spl.git
cd spl
composer install

# run everything: code style, PHPStan, tests (stops at the first failure)
composer check
```

`composer check` must pass before a change is merged.

## Coding Standards

PHP-CS-Fixer checks `src/` and `tests/`. The configuration is in `.php-cs-fixer.dist.php`; highlights are:

- PER-CS2.0 as the base standard
- Opening braces on the same line for classes, functions and control structures
- `else`/`catch` on the next line
- Blank lines allowed

```bash
composer cs-check   # show what would change
composer cs-fix     # fix it
```

## Static Analysis with PHPStan

PHPStan analyses `src/` at level 8 with the strict rules and deprecation rules extensions. The configuration is in `phpstan.neon`; highlights are:

- `SPL_ROOT`/`SPL_DEBUG` "constant not found", `new static()` and array value type errors are ignored
- `SPL_CLI` is treated as a runtime value
- These strict rules are turned off: `booleansInConditions`, `disallowedEmpty`, `disallowedLooseComparison` and `disallowedShortTernary`

`phpstan-baseline.neon` holds a few known errors in `src/`. Fix new errors rather than hiding them: don't add `@phpstan-ignore` comments, `ignoreErrors` entries or baseline entries.

```bash
composer phpstan            # analyse (0 errors expected)
composer phpstan-baseline   # regenerate the baseline after fixing a baselined error
composer phpstan-fix        # list the errors without the baseline (default 50)
```

`phpstan-fix` uses its own copy of the configuration, which lacks the `SPL_CLI` setting, so it also lists two false positives in `src/SPL.php`.

## Testing

PHPUnit 12, configured in `phpunit.xml.dist`. A test run fails on any warning, notice, deprecation, risky test or stray output.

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
