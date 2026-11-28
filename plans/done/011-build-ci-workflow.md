# 011 — GitHub Actions CI, PHPStan over tests, Dependabot

Status: done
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
- `phpstan/phpstan-phpunit` 2.1.4 with `tests` added to `paths`: 604 errors. 527 are strict
  rules' "Dynamic call to static method PHPUnit\Framework\Assert::..." (`$this->assertSame()` etc.),
  66 are "Call to an undefined method spl\web\Response::getBody()" and friends (the magic getters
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

## Decisions

| #   | Decision | Chosen | Rejected | Why | Source |
|-----|----------|--------|----------|-----|--------|
| D1  | Scope | The four agreed items (workflow, PHPStan over tests, Dependabot, docs) | Coverage, Rector, Mago, PHPStan level, repo settings | Agreed | user |
| D2  | Jobs and PHP versions | `checks` on 8.4 (validate --strict, install, audit, cs-check, phpstan); `tests` matrix 8.4/8.5/8.6 on the lock; `lowest` on 8.4 | Analysis on every version | Agreed | user |
| D3  | PHP 8.6 leg | A normal (blocking) leg; made `continue-on-error` only if it fails for a reason outside this repo, with the reason recorded | Experimental from the start | setup-php 2.40.0 provides 8.6 (nightly), and the agreed rule is to mark it experimental only on an outside failure | user (rule), self (applied) |
| D4  | Hardening | `permissions: contents: read`; actions pinned to full commit SHAs with `# vX.Y.Z`; `persist-credentials: false` on checkout; `concurrency` on `${{ github.workflow }}-${{ github.ref }}` with cancel-in-progress; `timeout-minutes` 10 (checks) / 15 (tests, lowest); triggers `pull_request` and `push` to `master` only (no `pull_request_target`) | Tag pins; default token permissions | Agreed; no job needs to write or a secret | user (list), self (`persist-credentials`, numbers) |
| D5  | Action versions | actions/checkout v7.0.1, actions/cache v6.1.0, shivammathur/setup-php 2.40.0 | Older majors (checkout v6, cache v5) | Newest release of each, looked up with `gh api` | self |
| D6  | Runner | `ubuntu-latest` | `ubuntu-24.04` pinned | setup-php installs the PHP version on any image, and a pinned label needs manual bumps Dependabot can't make | self |
| D7  | PHP extensions | `curl, mbstring, pdo_sqlite, posix` via a workflow-level `env.PHP_EXTENSIONS`, `coverage: none` | setup-php defaults only; a list per job | The suite calls `posix_geteuid()` unguarded and needs pdo_sqlite; one list can't drift between jobs | self |
| D8  | `error_reporting` in test jobs | `ini-values: error_reporting=-1` in `tests` and `lowest` | setup-php's production php.ini default (no `E_DEPRECATED`) | Child PHP processes (fixtures, `php -S`) then report deprecations as SPL's debug mode intends; the suite passes this way locally | self |
| D9  | Composer cache | `actions/cache` on `composer config cache-files-dir`, one key per job (`composer-${{ runner.os }}-checks|tests-php<version>|lowest-<hash>`, hashing `composer.lock`, or `composer.json` for lowest), restore-keys `composer-${{ runner.os }}-` | `ramsey/composer-install`; no cache | One fewer third-party action to pin and trust; downloads are the slow part | self |
| D10 | Reuse between jobs | Repeat the short setup steps per job, sharing the extension list through `env` | A local composite action; YAML anchors | Three jobs; a composite action adds a file and indirection for ~10 lines | self |
| D11 | Detecting a too-low Twig minimum | New `tests/SPLTest.php` child-process test: `SPL::render()` in debug mode with `error_reporting=-1` prints the template and nothing on stderr | Rely on the existing suite | The existing suite passes on twig 3.0.4 because PHPUnit masks `error_reporting()` in-process, while real debug apps crash on it | self |
| D12 | Twig minimum | `^3.9` (lowest version whose debug render passes on 8.4); `composer update --lock` for the content-hash only | Keep `^3.0` | 3.8.0 and below throw on PHP 8.4 in debug mode (Context) | self |
| D13 | PHPStan in `lowest` | Run `composer phpstan` there if it reports 0 errors after `--prefer-lowest`; otherwise leave it out and record why | Always; never | Checks SPL against the minimum Twig API when it's clean, without chasing PHPStan-version noise | self (rule from user's "decide") |
| D20 | Composer's security blocking in `lowest` | `COMPOSER_NO_BLOCKING=1` and `--no-audit` on the `composer update --prefer-lowest` step only | Default blocking; raising minimums to the first versions without advisories | Composer 2.11 (what `composer:v2` installs) blocks every version with an advisory, so lowest resolves twig 3.31.1 and PHPUnit 12.5.8 instead of the declared 3.9.0 and 12.0.0, and the job would no longer test the declared minimums. Raising minimums for security is a policy change outside the agreed scope (Follow-ups) | self |
| D14 | phpstan-phpunit | `^2.1` in require-dev; include `extension.neon` and `rules.neon` | extension only | `rules.neon` reports nothing of its own on this suite, so it costs nothing and guards future tests | self |
| D15 | 527 "Dynamic call to static method" errors | Call PHPUnit's static assertions statically (`self::assertSame()`), applied and enforced by php-cs-fixer's `php_unit_test_case_static_method_calls` (`call_type: self`) in `.php-cs-fixer.dist.php`, which needs `setRiskyAllowed(true)` (no risky rule set is enabled) | Turning off strict rules' `dynamicCallOnStaticMethod` | Turning it off would drop the check for `src/` too and is a relaxation; the fixer rule makes `composer cs-fix` correct new tests | self |
| D16 | 66 "undefined method Response::getBody()" errors | `@method` tags for the six magic getters on `spl\web\Response`'s class docblock (docblock only) | A PHPStan stub file; calling `__call()` in tests | Follows `src/DB.php:24-43`; the docs belong next to `__call()`; no behaviour change (reported as the one src/ change) | self |
| D17 | The 11 one-off test errors | Fix each in the test: restructure the `fsockopen` loop; `@return int` on the deliberately untyped CLI handler; readonly check through `ReflectionProperty::setValue()`; drop the always-true `assertInstanceOf`; read `Http::DEFAULTS` through `ReflectionClassConstant`; first-class callables in the multipart provider; `scandir() ?: []`; anonymous `Connection` subclass calls the parent constructor with an in-memory SQLite URL; `max(1, ...)` for `fread()`; a public getter on the anonymous class so its private property is read; fix the provider's key type | Ignores | Each keeps what the test checks (details in M2) | self |
| D18 | Dependabot | `composer` and `github-actions` at `/`, `interval: monthly`; one group per ecosystem for `minor` and `patch` (majors get their own PRs); composer `versioning-strategy: increase-if-necessary`; commit prefixes `chore` + scope (composer) and `ci` (actions) | Weekly; `increase` (raises users' minimums on every minor); `lockfile-only` (never proposes majors) | A library should keep its minimums; majors need a deliberate review | user (monthly, grouping), self (rest) |
| D19 | Where doc updates go | With the milestone that changes the behaviour | One docs milestone | No stale-docs window between commits | self |

## Requirements

- MUST run CI on `pull_request` and on `push` to `master`, with top-level `permissions:
  contents: read`, no `pull_request_target`, no secrets, every `uses:` pinned to a 40-character
  commit SHA with a `# vX.Y.Z` comment, a `concurrency` group per workflow and ref with
  `cancel-in-progress: true`, and `timeout-minutes` on every job.
  - AC: actionlint v1.7.12 reports nothing for `.github/workflows/ci.yml`;
    `rg -n 'uses:' .github/workflows/ci.yml` shows only `@<40 hex> # v` pins.
- MUST run a `checks` job on PHP 8.4: `composer validate --strict`, `composer install`,
  `composer audit`, `composer cs-check`, `composer phpstan`.
  - AC: on the PR, the checks job passes and its log shows the five steps.
- MUST run a `tests` job on PHP 8.4, 8.5 and 8.6 with `composer install` from the lock and
  `composer test`, extensions per D7, no coverage driver, `error_reporting=-1`.
  - AC: on the PR, the three legs pass, or the 8.6 leg is `continue-on-error` with an outside
    cause recorded (D3).
- MUST run a `lowest` job on PHP 8.4: `composer update --prefer-lowest --prefer-stable`, then
  `composer test` (and `composer phpstan` per D13), and the declared minimums MUST pass it.
  - AC: on the PR, the lowest job passes.
  - AC: locally, the new render test fails with twig 3.8.0 at lowest and passes with 3.9.0.
- MUST cache Composer downloads (D9).
  - AC: a job log shows the cache step restoring or saving a `composer-` key.
- MUST declare `twig/twig: ^3.9` and keep `composer.lock` in sync (content-hash only).
  - AC: `composer validate --strict` passes; `git diff master -- composer.lock` adds only the phpstan-phpunit
    package (M2) and changes `content-hash` (M2, M3).
- MUST analyse `src/` and `tests/` with PHPStan, phpstan-phpunit's `extension.neon` and
  `rules.neon`, with 0 errors, no baseline, no new `ignoreErrors`, no new `@phpstan-ignore`.
  - AC: `composer phpstan` prints `[OK] No errors`; `rg -n 'phpstan-ignore' src tests` lists
    the same comments as master (line numbers may shift); `git diff master -- phpstan.neon` adds only `tests` to `paths` and
    the two includes.
- MUST keep test behaviour: same tests, no test removed or skipped.
  - AC: `composer test` runs 420 + 1 (D11) tests, all OK.
- MUST NOT change src/ behaviour; the only src/ change is D16's docblock.
  - AC: `git diff master -- src` touches only comment lines in `src/web/Response.php`.
- MUST add `.github/dependabot.yml` per D18.
  - AC: the file parses as YAML with both ecosystems, `monthly`, and a `minor`/`patch` group
    each (`yq` read).
- MUST document CI (what runs, which PHP versions, how to reproduce locally), PHPStan over
  `tests/`, the static assertion style and Dependabot in CONTRIBUTING.md, and the Twig minimum in
  AGENTS.md.
  - AC: `rg -n 'analyses .src/. at|src/. analyses with 0' CONTRIBUTING.md` finds nothing;
    CONTRIBUTING.md has a CI section naming 8.4, 8.5, 8.6 and the three jobs; AGENTS.md says
    `twig/twig ^3.9`.
- MUST pass `composer check` locally.
  - AC: `composer check` exits 0.

Out of scope: coverage, Rector, Mago, PHPStan level, existing `ignoreErrors`, src/ behaviour,
branch protection and other repository settings, Dependabot auto-merge.

## Design

### Overview

One workflow with three jobs that call the existing composer scripts, so CI runs what a
contributor runs. PHPStan's `paths` gain `tests` with the PHPUnit extension, and the test errors
are fixed in the tests (plus one docblock in src/). A new child-process test makes the lowest-deps
job able to see a too-old Twig, and the Twig minimum is raised to the version that passes it.

### Stack

- shivammathur/setup-php (new, agreed): PHP 8.4–8.6 with extensions and Composer.
- actions/checkout, actions/cache (new): checkout and the Composer download cache.
- phpstan/phpstan-phpunit (new, require-dev, agreed): PHPUnit-aware types and rules.
- actionlint (local tool only, not committed): `go install …@v1.7.12` into a temp GOBIN.

### Code structure

- `.github/workflows/ci.yml` (new), `.github/dependabot.yml` (new).
- `phpstan.neon`, `.php-cs-fixer.dist.php`, `composer.json`, `composer.lock`.
- `src/web/Response.php`: class docblock only.
- Tests: the files named in D17, plus the bulk `self::` rewrite; new test in `tests/SPLTest.php`
  following `testWebExceptionWithUnknownStatusIsReportedAsServerError` (`runFixture()` with
  `$env` and `$ini`).

### Non-functional

- Security: read-only `GITHUB_TOKEN`, no secrets, no `pull_request_target`, no
  `${{ github.event.* }}` interpolated into `run:`, checkout without persisted credentials,
  actions pinned by SHA (Dependabot bumps the SHA and the comment).
- Time: `timeout-minutes` 10/15; the suite takes ~10 s locally.

### Config / infra

- Workflow env: `PHP_EXTENSIONS`. setup-php inputs: `php-version`, `extensions`,
  `coverage: none`, `ini-values: error_reporting=-1` (test jobs), `tools: composer:v2`.
- No secrets or repository settings. Required checks are for the user to set (Follow-ups).

## Milestones

### [x] M1 — CI workflow runs checks and the test matrix

- **Approach:** Write `.github/workflows/ci.yml` with `checks` and `tests` jobs per D2–D10
  (job names `Checks (PHP 8.4)` and `Tests (PHP ${{ matrix.php }})`, `fail-fast: false`).
  Steps: checkout → setup-php → cache dir to `$GITHUB_OUTPUT` → actions/cache → composer
  commands with `--no-interaction --no-progress`. Install actionlint v1.7.12 with
  `GOBIN=/tmp/actionlint-bin go install github.com/rhysd/actionlint/cmd/actionlint@v1.7.12` and
  fix what it reports. CONTRIBUTING.md: new "Continuous integration" section (jobs, PHP versions,
  local equivalents incl. `error_reporting=-1`) and posix in the setup extension list.
- **Test seam:** actionlint; the composer commands the jobs run, locally.
- **Deliverable:** a valid workflow that runs the agreed checks and matrix.
- **Verify:** `actionlint .github/workflows/ci.yml` prints nothing and exits 0;
  `composer validate --strict && composer audit && composer check` exit 0.
- **Outcome:** `.github/workflows/ci.yml` with `Checks (PHP 8.4)` and `Tests (PHP 8.4|8.5|8.6)`;
  CONTRIBUTING.md gained a Continuous Integration section and posix in the setup extensions.
  actionlint v1.7.12 (built into /tmp, shellcheck integration on) exit 0 with no output;
  `composer validate --strict`, `composer audit` exit 0; `composer check` OK (420 tests).

### [x] M2 — PHPStan analyses tests/ with phpstan-phpunit

- **Approach:** `composer require --dev phpstan/phpstan-phpunit:^2.1`; add `tests` to `paths` and
  both includes to `phpstan.neon`. Add `php_unit_test_case_static_method_calls` (`call_type:
  self`) to `.php-cs-fixer.dist.php` and run `composer cs-fix`. Add the `@method` tags (D16):
  `getStatus(): array{code: int, message: string}`, `getBody(): string`, `getHeaders():
  array<string, string>`, `getCookies()` with the `$cookies` property's `@var` shape, `getHeader(string $name):
  ?string`, `getCookie(string $name)` returning one cookie of that shape or null.
  Fix the D17 errors, re-run PHPStan and fix anything the narrowing reveals the same way.
  CONTRIBUTING.md: PHPStan section covers `src/` and `tests/` and phpstan-phpunit; Coding
  Standards notes static assertion calls.
- **Test seam:** `composer phpstan`; the suite itself proves behaviour is kept.
- **Deliverable:** `composer phpstan` reports 0 errors over src/ and tests/.
- **Verify:** `composer check` exits 0 with 420 tests; `git diff master -- src` is comment-only;
  `rg -n 'phpstan-ignore' src tests` has master's comments only.
- **Outcome:** phpstan-phpunit 2.1.4 (`^2.1`) with `extension.neon` and `rules.neon`; `tests` in
  `paths`. `composer cs-fix` with the new rule rewrote 17 test files to `self::` calls; the risky
  fixer needed `setRiskyAllowed(true)` (recorded in D15). `@method` tags on `Response` (D16) and
  the 11 one-off fixes (D17); the `HttpResponse` readonly check now gets the same `Error`
  (`Cannot modify readonly property spl\HttpResponse::$body`) through `ReflectionProperty`.
  `composer check`: cs 0, PHPStan `[OK] No errors` over src/ and tests/, 420 tests OK (1092
  assertions: one fewer, the dropped always-true `assertInstanceOf`). `git diff master -- src`
  adds only ` * ` docblock lines; `rg -n 'phpstan-ignore' src tests` shows master's 3 comments.
  The lock adds only phpstan/phpstan-phpunit.

### [x] M3 — Lowest-dependencies job verifies the declared minimums

- **Approach:** Add the D11 test to `tests/SPLTest.php`: a `templates/hello.twig` in the temp root
  using `if`, `for`/`loop`, a filter, `default` and `set`; `runFixture()` with `APP_DEBUG=true`
  and `error_reporting=-1`; assert exit 0, the exact stdout and empty stderr. In a temp copy
  under /tmp, see it fail with `composer update --prefer-lowest --prefer-stable --with
  twig/twig:3.8.0` and pass with 3.9.0, then delete the copy. Set `twig/twig: ^3.9`, `composer update --lock`. Add
  the `lowest` job (`Tests (PHP 8.4, lowest dependencies)`), then apply D13 after running
  `composer phpstan` at lowest. AGENTS.md: `twig/twig ^3.9`; CONTRIBUTING.md CI section: the
  lowest job.
- **Test seam:** the fixture's exit code, stdout and stderr; the lowest job.
- **Edge cases:** a dependency other than Twig fails at lowest → raise its constraint the same
  way if that's enough, otherwise Hard stop.
- **Deliverable:** the lowest job and a Twig minimum that passes it.
- **Verify:** temp copy: new test fails at twig 3.8.0, passes at 3.9.0, full suite passes at
  lowest; worktree: `composer validate --strict`, `composer check`, actionlint exit 0.
- **Outcome:** `testDebugRenderRaisesNoDeprecations` in `tests/SPLTest.php`. In a /tmp copy at
  lowest: it fails with twig 3.8.0 (`ErrorException ... Implicitly marking parameter $index as
  nullable is deprecated`) and passes with 3.9.0. `twig/twig: ^3.9`, `composer update --lock`
  (lock diff: content-hash plus the M2 phpstan-phpunit entry). With Composer 2.11.3 and
  `COMPOSER_NO_BLOCKING=1` (D20) `--prefer-lowest --prefer-stable` resolves twig 3.9.0, PHPUnit
  12.0.0, PHPStan 2.3.0, phpstan-phpunit 2.1.0; there 421 tests OK (with `error_reporting=-1`
  via an extra ini scan dir) and PHPStan `[OK] No errors`, so D13 puts `composer phpstan` in
  the job. Worktree: `composer validate --strict` OK, `composer check` OK (421 tests),
  actionlint exit 0. AGENTS.md says `twig/twig ^3.9`; CONTRIBUTING.md lists the job.

### [x] M4 — Dependabot keeps Composer and Actions up to date

- **Approach:** `.github/dependabot.yml` per D18. CONTRIBUTING.md: one paragraph on Dependabot
  in the CI section.
- **Test seam:** the YAML file.
- **Deliverable:** monthly grouped update PRs once merged.
- **Verify:** `yq '.updates[] | [."package-ecosystem", .schedule.interval, (.groups | keys)]'
  .github/dependabot.yml` shows both ecosystems, `monthly` and one group each; `composer check`
  exits 0.
- **Outcome:** `.github/dependabot.yml` per D18; CONTRIBUTING.md paragraph. `yq` shows
  `["composer","monthly",["composer-minor-patch"]]` and
  `["github-actions","monthly",["github-actions-minor-patch"]]`; check-jsonschema 0.35.0
  (`vendor.dependabot`, `vendor.github-workflows`) validates both files; `composer check` OK.

## Deviations

- M3: added D20 (`COMPOSER_NO_BLOCKING=1` in the lowest job). Found while verifying: with Composer
  2.11.3, `--prefer-lowest` skips every version with a security advisory, so without it the job
  would not test the declared minimums. No scope change.
- CI fix round 1: the 8.6 leg failed `SPLTest::testLogWriteFailureStillReportsTheError` (both
  data sets) because PHP 8.6.0-dev's warning reads `file_put_contents(): Failed to open stream: Is a
  directory`, without the path 8.4/8.5 print. The test now matches the message with the path
  optional (still requiring the function, `Failed to open stream` and `Is a directory`). A test
  assumption, not an outside failure, so the leg stays blocking (D3). Run 46165333392: the other
  four jobs passed.
- M3: cache keys are per job rather than shared (D9), so the parallel jobs don't race to save one
  key. No scope change.

## Risks

- `tools: composer:v2` floats: a new Composer default can change CI without a repo change.
- `composer audit` in the checks job turns CI red when a locked package gets a new advisory, with
  no code change; the fix is a Dependabot (or manual) update.

- PHP 8.6 is a nightly (`8.6.0-dev`): a leg can break for reasons outside the repo after merge.
- No local PHP 8.5/8.6: their results come only from CI.
- Twig 3.9 at lowest is verified on PHP 8.4 only; a user on 8.5/8.6 with an old Twig may still
  see that PHP version's deprecations.

## Review

- Plan review: one pass, done by the orchestrator itself against PLAN-REVIEW.md (no reviewer
  subagent can be spawned in this session). Fixed: ⚠️ M2 `getCookies()` shape contradicted the
  property's `@var` (now references it); ℹ️ phpstan-ignore AC ignored line shifts from the new
  docblock; ℹ️ D17's private-property fix was vague (now a public getter); ℹ️ composer.lock AC
  didn't say which milestone changes what; ℹ️ M3 didn't say the /tmp copy is deleted. Checked
  and fine: every named file exists or is marked new, the composer scripts exist, the posix and
  PHPUnit/SPL error-handler claims (`SPLTest.php:302`, `ErrorHandler.php:275`, `SPL.php:236`),
  `DB.php:24-43` `@method` pattern, `runFixture()` `$ini` parameter. No ❌, so no second pass.
- Code review: two passes by the orchestrator itself against CODE-REVIEW.md (no reviewer
  subagent can be spawned in this session), base d275322, 28 files. The bulk `self::` rewrite was
  checked by diffing master's tests with `$this->assert*|fail|markTest*(` mapped to `self::`
  against HEAD: only the D17 edits and the new test remain.
  - `general`: fixed ℹ️ `tests/util/DebugTest.php`: the new `secret()` getter had no reason
    given and looked deletable (comment added). Checked and fine: each D17 change keeps what its
    test checks (the readonly test gets the same `Error`; the multipart test still sends through
    `Http::post`/`Http::put`; `makeDSN()` still parses without a network connection); the new
    test asserts the exact exit/stdout/stderr; docs match the workflow.
  - `risk` (run: the diff adds CI, which runs repository and dependency code): no change needed.
    Checked: `pull_request` only (no `pull_request_target`/`workflow_run`), top-level `contents:
    read`, no secrets referenced, no `${{ github.event.* }}` or other PR-controlled expressions in
    `run:` (only `composer config cache-files-dir` into `$GITHUB_OUTPUT`), `persist-credentials:
    false`, all three actions pinned to commit SHAs resolved with `gh api` (setup-php's annotated
    tag dereferenced). PR caches are scoped to the PR ref, so a PR can't poison `master`'s cache.
    `COMPOSER_NO_BLOCKING=1` installs versions with advisories only in the lowest job, which has a
    read-only token and no secrets. Rejected ⚠️ "pin Composer instead of `composer:v2`": a new
    Composer default can change CI (as 2.11's blocking did), but a pinned version misses fixes and
    Dependabot can't bump it; recorded under Risks.
- Merge risk: Low: src/ changes only by a docblock and the failure paths are CI misconfiguration
  (visible on this PR's run) or the twig/twig `^3.9` floor stopping an app pinned to Twig <3.9
  from updating SPL, which is easy to see in Composer's output and to revert.

## Outcome

Delivered `.github/workflows/ci.yml` (Checks on 8.4; Tests on 8.4/8.5/8.6; lowest dependencies on
8.4), PHPStan over src/ and tests/ with phpstan-phpunit (604 test errors fixed, 0 left),
`twig/twig: ^3.9` with a regression test, `.github/dependabot.yml`, and docs. Local evidence:
`composer check` OK (cs 0, PHPStan 0, 421 tests), actionlint v1.7.12 clean, lowest deps pass in a
/tmp copy. Not verified locally: PHP 8.5/8.6 (CI only).

PR: https://github.com/simon-downes/spl/pull/12
CI: passed (run https://github.com/simon-downes/spl/actions/runs/46165490299 at 876540a, after one fix
round for the 8.6 leg): Checks (PHP 8.4) pass; Tests (PHP 8.4) pass, PHP 8.4.28, 421 tests;
Tests (PHP 8.5) pass, PHP 8.5.13, 421 tests; Tests (PHP 8.6) pass, setup-php's 8.6.0 nightly, 421
tests; Tests (PHP 8.4, lowest dependencies) pass, twig 3.9.0, PHPStan OK, 421 tests. Every job
restored a `composer-Linux-` cache key. No leg is experimental.

## Follow-ups

- Every twig/twig release below 3.31.1 and PHPUnit below 12.5.8 has a security advisory
  (Composer 2.11 audit). Composer now blocks them for users by default, but the user may want to
  raise `twig/twig` to `^3.31.1` as a security floor; that's a policy choice, not a compatibility
  need.
