# 012 — PHPUnit 13 and raised dependency floors

Status: done
Branch: build-it/012-phpunit13-dep-floors (base: master @ a289c64)
Worktree: /workspace/.git/build-it-worktrees/012-phpunit13-dep-floors

## Objective

The test suite runs on PHPUnit 12 and `composer.json` declares minimums well below the
versions actually used, including a Twig floor (`^3.9`) that allows releases with known
security advisories. When done, the suite runs on PHPUnit 13.4 with zero PHPStan errors and
zero PHPUnit deprecations, the declared minimums match the security floor and the dev tools
in use, the lowest-dependency combination passes locally and in CI, and the docs state the
new versions.

## Context

Scope agreed with the user up front (no interview). Facts established before the build, on
master:

- PHPUnit 14 is unreleased; the latest stable is 13.4.8 (PHP >= 8.4.1). With it all 421
  tests pass, cs-check is clean, and none of the APIs removed in 13.0 are used.
- With PHPUnit 13, PHPStan's deprecation rules report 14 errors: `expectExceptionMessage()`
  is deprecated (phpunit #6560). Replacements since 13.2: `expectExceptionMessageIs()`
  (exact `===`) and `expectExceptionMessageIsOrContains()` (the old `str_contains` semantics).
  Calls: tests/CLITest.php (4), tests/database/ConnectionTest.php (3),
  tests/web/ResponseTest.php (3), tests/web/AppTest.php (2), tests/util/EnvTest.php (1),
  tests/SPLRenderTest.php (1).
- PHPUnit 13.4 reports two runner deprecations from `phpunit.xml.dist`:
  `executionOrder="depends,defects"` (use `resolveDependencies="true"` and an order without
  `depends`) and validation against a deprecated schema. `--migrate-configuration` rewrites
  the file heavily, so it is migrated by hand.
- Packagist advisories: every twig/twig release < 3.31.1 is affected (3.31.0 by
  CVE-2026-133763..133768 and CVE-2026-133770). None for phpunit, phpstan, phpstan-* or
  php-cs-fixer.

Codebase facts: CI (`.github/workflows/ci.yml`) has a Checks job (8.4: `composer validate
--strict`, install, `composer audit`, cs-check, phpstan), Tests on 8.4/8.5/8.6 with the lock,
and a lowest-dependencies job (8.4, `COMPOSER_NO_BLOCKING=1 composer update --prefer-lowest
--prefer-stable --no-audit`, phpstan, tests). Installed direct versions on master: phpunit
12.5.45, twig 3.31.1, phpstan 2.3.7, phpstan-strict-rules 2.1.2, phpstan-phpunit 2.1.4
(latest), phpstan-deprecation-rules 2.0.6 (latest), php-cs-fixer 3.95.32. No test uses
`#[Depends]`. Version mentions in docs: AGENTS.md:24 (`twig/twig ^3.9`), CONTRIBUTING.md:65
(`PHPUnit 12`); README.md states none.

Out of scope (user): PHPStan level changes, the readonly-class/language refactor, coverage,
any src/ behaviour change, GitHub repository settings.

## Baseline

- Check commands: `composer check` (cs-check, phpstan, phpunit), `composer validate --strict`,
  `composer audit`
- Setup: `composer install` in the worktree (no untracked config needed)
- Setup leftovers: none (`vendor/` and `.phpunit.cache` are gitignored)
- Failing before this work: none (cs 0 files, PHPStan 0 errors, 421 tests OK, no PHPUnit
  deprecations on 12.5.45)
- Not included: the untracked `prompts/` directory in /workspace (unrelated)

## Decisions

| #  | Decision | Chosen | Rejected | Why | Source |
|----|----------|--------|----------|-----|--------|
| D1 | PHPUnit constraint | `^13.4` | `^12.0 \|\| ^13.0`; `^13.0` | 13.2 added the replacement assertions and 13.4 the `executionOrder` change the config migration relies on; 14 is unreleased | user |
| D2 | Replacing `expectExceptionMessage()` | `expectExceptionMessageIs()` where the test passes the complete message (confirmed by the test passing), `expectExceptionMessageIsOrContains()` for fragments | all `IsOrContains` (no tightening); suppressing the deprecation | keeps every test's meaning and tightens exact ones | user |
| D3 | Migrating `phpunit.xml.dist` | by hand: `resolveDependencies="true"` + `executionOrder="defects"`, every other attribute and element kept | `--migrate-configuration` output as-is | the tool's rewrite drops/reshapes existing settings (trial on master) | user |
| D4 | Twig floor | `^3.31.1` | `^3.9` (current) | every release below 3.31.1 has a security advisory | user |
| D5 | Dev tool floors | phpstan `^2.3`, strict-rules `^2.1`, phpstan-phpunit `^2.1`, deprecation-rules `^2.0`, php-cs-fixer `^3.95` | keeping the old floors | the minor versions in use; the lowest job then tests tool versions the config is known to work with | user |
| D6 | Lock update | `composer update phpunit/phpunit --with-all-dependencies` (M1), then `composer update --lock` for the floor-only changes (M2) | full `composer update` | the other constraints already match the locked versions, so a targeted update keeps unrelated transitive bumps (Dependabot's job) out of this diff | self |
| D7 | Lowest-deps check | locally in a scratch copy under /tmp, plus the CI job | CI only | user wants CI not to be the first place it fails | user |
| D8 | Schema location in `phpunit.xml.dist` | keep `vendor/phpunit/phpunit/phpunit.xsd` | versioned `https://schema.phpunit.de/13.4/phpunit.xsd` | the local path always matches the installed PHPUnit, including the lowest job's 13.4.0 | self |
| D9 | Docs | change only the two version mentions (AGENTS.md:24, CONTRIBUTING.md:65) | rewriting the dependency sections | user asked for minimal | user |

## Requirements

- MUST require `phpunit/phpunit: ^13.4` and lock a 13.4.x release.
  - AC: `composer show phpunit/phpunit` reports 13.4.x; composer.json has `^13.4`.
- MUST analyse with zero PHPStan errors under PHPUnit 13, without new ignores or a baseline.
  - AC: `composer phpstan` prints `[OK] No errors`; `rg expectExceptionMessage\( tests` finds nothing; `phpstan.neon` unchanged.
- MUST keep every test passing with unchanged meaning.
  - AC: `composer test` reports `OK (421 tests, …)`; each `Is` call site passes with exact matching.
- MUST produce zero PHPUnit deprecations of any kind, keeping every existing runner setting.
  - AC: `vendor/bin/phpunit --display-phpunit-deprecations --display-deprecations` ends `OK` with no deprecation section; the `phpunit.xml.dist` diff touches only the execution-order attributes.
- MUST declare `twig/twig: ^3.31.1` and the dev floors in D5.
  - AC: composer.json shows them; `composer validate --strict` and `composer audit` pass.
- MUST pass phpstan and the tests with the lowest allowed versions.
  - AC: in a scratch copy, `COMPOSER_NO_BLOCKING=1 composer update --prefer-lowest --prefer-stable --no-audit`, then `composer phpstan` and `composer test` pass.
- MUST state the new Twig and PHPUnit versions in the docs.
  - AC: AGENTS.md says `twig/twig ^3.31.1`; CONTRIBUTING.md says PHPUnit 13.
- MUST pass every CI job on the PR.
  - AC: `pr.py ci` reports all jobs passing.

Out of scope: PHPStan level, readonly/language refactors, coverage, src/ behaviour, repo
settings, unrelated transitive dependency bumps.

## Design

### Overview

A dependency upgrade in two slices: PHPUnit 13.4 with the test and config migrations it
forces, then the declared floors, the lowest-deps verification and the docs.

### Config / infra

- `composer.json` constraints (D1, D4, D5) and `composer.lock`.
- `phpunit.xml.dist`: `executionOrder="depends,defects"` becomes `resolveDependencies="true"`
  plus `executionOrder="defects"`; nothing else changes.
- `.github/workflows/ci.yml` unchanged: its lowest job picks up the new floors.

## Milestones

### [x] M1 — Run the suite on PHPUnit 13.4 with no deprecations

- **Approach:** set `phpunit/phpunit: ^13.4` in composer.json and run
  `composer update phpunit/phpunit --with-all-dependencies`. Replace each of the 14
  `expectExceptionMessage()` calls: first try `expectExceptionMessageIs()` and run that
  test; keep it if it passes, otherwise use `expectExceptionMessageIsOrContains()` (the
  message is a fragment). Migrate `phpunit.xml.dist` per D3/D8. ⚠️ If the "deprecated
  schema" notice remains after the attribute change, find which element fails 13.4's schema
  (`xmllint --schema vendor/phpunit/phpunit/phpunit.xsd`) and fix that, still keeping behaviour.
- **Test seam:** the existing test suite and the PHPUnit runner output.
- **Deliverable:** `composer check` passes on PHPUnit 13.4.x with zero deprecations.
- **Verify:** `composer check` passes (0 cs fixes, `[OK] No errors`, `OK (421 tests`);
  `vendor/bin/phpunit --display-phpunit-deprecations --display-deprecations` ends `OK` with no
  deprecation lines; `rg -n 'expectExceptionMessage\(' tests` finds nothing.
- **Outcome:** phpunit 13.4.8 locked (`composer update phpunit/phpunit -W` moved only
  phpunit's own dependencies, sebastian/* and phpunit/*, plus nikic/php-parser 5.9.0 → 5.10.0
  for php-code-coverage 14, and dropped theseer/tokenizer). With every call switched to
  `expectExceptionMessageIs()`, 12 runs (4 call sites) failed on exact matching; those 4 became
  `IsOrContains`: SPLRenderTest:55 (Twig appends `("<path>")`), ConnectionTest:227 (the
  message continues `: <url>`), AppTest:114 (the key is quoted inside a longer message),
  ResponseTest:103 (`Malformed UTF-8 characters, possibly incorrectly encoded`). The other 10
  stay `Is`: ConnectionTest:220/303, EnvTest:241, ResponseTest:96/178, CLITest:384/468/477/489,
  AppTest:225. `phpunit.xml.dist`: `executionOrder="depends,defects"` → `executionOrder="defects"`
  + `resolveDependencies="true"`, nothing else; `xmllint --schema vendor/phpunit/phpunit/phpunit.xsd`
  rejects only the old `executionOrder` value and accepts the new file, so the
  deprecated-schema notice had the same cause. Evidence: `composer check` → 0 files to fix,
  `[OK] No errors`, `OK (421 tests, 1096 assertions)`; `phpunit --display-phpunit-deprecations
  --display-deprecations --display-all-issues` → `OK`, no issue sections; no
  `expectExceptionMessage(` left in tests/.

### [x] M2 — Raise the declared floors and verify the lowest versions

- **Approach:** set the D4/D5 constraints, run `composer update --lock`, confirm the lock's
  package versions are unchanged apart from M1. In a scratch copy of the worktree under /tmp (`rsync`
  without `vendor/` and `.git`, taken after the constraint change), run the CI lowest job's
  commands. Update AGENTS.md:24 and CONTRIBUTING.md:65 (D9). Delete the scratch copy.
- **Test seam:** Composer and the suite/PHPStan under the lowest versions.
- **Deliverable:** new floors declared and proven at both ends of the range.
- **Verify:** `composer validate --strict` and `composer audit` pass; `composer check` passes;
  in the scratch copy the lowest install resolves phpunit 13.4.0, twig 3.31.1 and the D5
  floors, and `composer phpstan` and `composer test` pass there.
- **Outcome:** composer.json now requires twig `^3.31.1`, phpstan `^2.3`, strict-rules `^2.1`
  (phpstan-phpunit `^2.1`, deprecation-rules `^2.0`, php-cs-fixer `^3.95` already matched D5).
  `composer update --lock` changed only the lock's `content-hash`; a name/version diff of the
  lock against M1's is empty. `composer validate --strict` → valid; `composer audit` → no
  advisories. Lowest scratch copy (tar of the worktree without vendor/.git, deleted after):
  resolved phpunit 13.4.0, twig 3.31.1, phpstan 2.3.0, strict-rules 2.1.0, phpstan-phpunit
  2.1.0, deprecation-rules 2.0.0, php-cs-fixer 3.95.5 (3.95.0–3.95.4 don't allow sebastian/diff
  9, which PHPUnit 13 needs, per `composer why-not`); `composer phpstan` → `[OK] No errors`;
  `php -d error_reporting=-1 vendor/bin/phpunit --display-phpunit-deprecations
  --display-deprecations` → `OK (421 tests, 1096 assertions)`; cs-check → 0 files. Docs:
  AGENTS.md:24 `twig/twig ^3.31.1`, CONTRIBUTING.md:65 `PHPUnit 13`.

## Deviations

## Risks

- Exact `expectExceptionMessageIs()` on messages produced by PHP itself or by Twig (e.g.
  `Unknown named parameter`) couples those tests to upstream wording on PHP 8.5/8.6 or a
  future Twig; the CI matrix shows it now, and a later wording change would fail loudly.
- The declared php-cs-fixer floor `^3.95` is effectively 3.95.5 alongside PHPUnit 13
  (3.95.0–3.95.4 cap sebastian/diff at 8); harmless for a dev tool.
- PHPUnit 13 requires PHP >= 8.4.1 while the library declares `php: ^8.4`; this only
  affects dev installs on 8.4.0.

## Review

- Plan review: 1 pass, done by the orchestrator against PLAN-REVIEW.md as a separate pass (no
  reviewer subagent tool in this session). Verified codebase claims: AGENTS.md:24 and
  CONTRIBUTING.md:65 hold the only version mentions, no `#[Depends]` in tests/, installed
  versions via `composer show --direct`, phpstan-phpunit 2.1.0 requires phpstan ^2.3.0 and
  conflicts only with phpunit < 7. Findings:
  - ⚠️ M2 Approach: `git archive HEAD` would copy the committed tree, which lacks the
    uncommitted constraint change. Fixed: copy the worktree with rsync after the change.
  - ℹ️ Risks: exact matching on PHP/Twig-produced messages may differ on 8.5/8.6. Kept as a
    Risk; the CI matrix checks it.
  No ❌, so no second pass.
- Code review: `general` and `risk`, run by the orchestrator as two separate passes against
  CODE-REVIEW.md (no reviewer subagent tool in this session), on `git diff a289c64...HEAD`
  (12 files) with full checks green first. `risk` ran because composer.json's `require` is a
  public constraint for consumers. One round; nothing to fix:
  - general ℹ️ php-cs-fixer `^3.95`: 3.95.0–3.95.4 can't be installed with PHPUnit 13
    (sebastian/diff 9), so the effective floor is 3.95.5. Rejected: D5 is the user's decision,
    Composer resolves 3.95.5 and the lowest run passes; recorded under Risks.
  - general ℹ️ ConnectionTest:227 and SPLRenderTest:55 have deterministic full messages and
    could be tightened to `Is` by changing the expected strings. Rejected: D2 keeps each test's
    expected value; changing them is beyond the migration.
  - risk: consumers with Twig < 3.31.1 locked must update Twig to take this version of spl;
    intended (security floor, D4), stated in the PR. No src/ change, no new input handling,
    no other `require` change; `phpunit/phpunit` and the tools are `require-dev` only.
  - Spec check: each MUST traced to M1/M2 evidence above; the CI MUST is checked by `pr.py ci`.
- Merge risk: Low: no src/ changes; the only consumer-visible change is the Twig floor within
  3.x, and test/tooling failures would show in CI rather than in users' apps.

## Outcome

The suite runs on PHPUnit 13.4 (locked 13.4.8) with the 14 deprecated
`expectExceptionMessage()` calls replaced (10 `Is`, 4 `IsOrContains`) and `phpunit.xml.dist`
migrated by one attribute change; composer.json declares twig `^3.31.1`, phpstan `^2.3`,
strict-rules `^2.1`; docs updated. Evidence: `composer check` (0 cs fixes, PHPStan `[OK] No
errors`, `OK (421 tests, 1096 assertions)`), no PHPUnit or PHP deprecations with
`--display-phpunit-deprecations --display-deprecations`, `composer validate --strict` and
`composer audit` clean, and the lowest versions pass phpstan and the tests locally. Not
verified locally: PHP 8.5/8.6 (CI only).

PR: https://github.com/simon-downes/spl/pull/14
CI: passed (run https://github.com/simon-downes/spl/actions/runs/46180957088 at 533a6b3: Checks 8.4, Tests 8.4/8.5/8.6, Tests 8.4 lowest dependencies all pass)

## Follow-ups