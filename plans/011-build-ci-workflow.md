# 011 — GitHub Actions CI, PHPStan over tests, Dependabot

Status: planning
Branch: build-it/011-ci-workflow (base: master @ d275322)
Worktree: /workspace/.git/build-it-worktrees/011-ci-workflow

## Objective

The repository has no CI: `composer check` only runs on a contributor's machine, on one PHP
version, against the locked dependencies. When done, every pull request and every push to
`master` runs the code checks on PHP 8.4, the test suite on PHP 8.4, 8.5 and 8.6, and the
tests against the lowest dependency versions `composer.json` allows; PHPStan also analyses
`tests/`; and Dependabot proposes monthly, grouped updates for Composer and GitHub Actions.

## Context

The user agreed the scope up front (no interview): `.github/workflows/ci.yml` with a checks job
(8.4: `composer validate --strict`, `composer audit`, cs-check, phpstan), a tests matrix
(8.4/8.5/8.6, locked deps, shivammathur/setup-php, no coverage), a lowest-dependencies job on
8.4 (raise a declared minimum if it's too low; anything more is a Hard stop); hardening
(`permissions: contents: read`, SHA-pinned actions, Composer cache, `concurrency`,
`timeout-minutes`, actionlint clean); PHPStan over `tests/` with `phpstan/phpstan-phpunit`, errors
fixed in code (no baseline, no new ignores, test behaviour kept); `.github/dependabot.yml`
(monthly, `composer` + `github-actions`, minor/patch grouped); short docs updates. Out of scope:
coverage, Rector, Mago, raising the PHPStan level, removing existing `ignoreErrors`, src/
behaviour changes (a src/ change only if the declared minimums need it, minimal and reported),
GitHub repository settings.

Codebase facts found during discovery:

- Composer scripts: `cs-check`, `cs-fix`, `phpstan` (`phpstan analyse --memory-limit=1G`),
  `test` (phpunit), `check` (all three). `composer.lock` is committed; `composer validate
  --strict` and `composer audit` pass on master.
- `phpstan.neon`: level 8, strict + deprecation rules, `paths: [src]`, no baseline; ignores for
  `SPL_ROOT`/`SPL_DEBUG`, `new static()` and array value types.
- The suite needs pdo_sqlite, curl, mbstring and posix (`tests/SPLTest.php:302` calls
  `posix_geteuid()` unguarded), starts `php -S` and socket fixture servers on 127.0.0.1, runs
  child PHP processes (`SPLTest::runFixture()` passes `-d` ini settings), and has pty tests that
  skip without a pty (`tests/CLITest.php:140`).
- PHPUnit's error handler sets `error_reporting()` to the unhandleable levels while a test runs
  (`vendor/phpunit/phpunit/src/Runner/ErrorHandler.php:275`), and SPL's debug handler skips
  errors not in `error_reporting()` (`src/SPL.php:236`). So inside the test process SPL never
  turns a dependency's deprecation into an exception; only child processes would.
- With `composer update --prefer-lowest --prefer-stable` the suite and PHPStan pass (twig 3.0.4,
  PHPUnit 12.0.0, PHPStan 2.1.0). But a direct `SPL::init()` + `SPL::render()` in debug mode with
  `error_reporting=-1` throws `ErrorException: Twig\Environment::getTemplateClass(): Implicitly
  marking parameter $index as nullable is deprecated` for twig 3.0.5, 3.5.0 and 3.8.0, and renders
  for 3.9.0 through 3.16.0 (others at their lowest). This machine's php.ini uses
  `error_reporting = E_ALL & ~E_DEPRECATED`, which hides this locally.
- `phpstan/phpstan-phpunit` 2.1.4 with `tests` added to `paths`: 605 errors. 543 are strict
  rules' "Dynamic call to static method PHPUnit\Framework\Assert::..." (`$this->assertSame()` etc.),
  51 are "Call to an undefined method spl\web\Response::getBody()" and friends (the magic getters
  in `Response::__call()`, `src/web/Response.php:190`), and 11 are one-off. None come from
  `rules.neon` rules.
- `src/DB.php:24-43` documents its magic methods with `@method` tags.
- Latest releases (`gh api`): actions/checkout v7.0.1 (3d3c42e5…), actions/cache v6.1.0
  (55cc8345…), shivammathur/setup-php 2.40.0 (eb7c497e…, annotated tag dereferenced),
  actionlint v1.7.12. setup-php 2.40.0 lists 8.4 and 8.5 as stable and 8.6 as a nightly
  (`8.6.0-dev`) on GitHub-hosted runners.

Conventions: CONTRIBUTING.md and AGENTS.md; conventional commits.

## Baseline

- Check commands: `composer check` (= `composer cs-check`, `composer phpstan`, `composer test`),
  `composer validate --strict`, `composer audit`
- Setup: `composer install` in the worktree; no untracked config copied
- Setup leftovers: none (`vendor/`, `.php-cs-fixer.cache`, `.phpunit.cache` are gitignored;
  `git status --short` was empty)
- Failing before this work: none (`composer check`: cs 0, phpstan 0, 420 tests OK)
- Not included: the user's untracked `prompts/` directory in /workspace (unrelated)
