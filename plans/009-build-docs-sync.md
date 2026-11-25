# 009 — Sync AGENTS.md, README.md and CONTRIBUTING.md with the code

Status: planning
Branch: build-it/009-docs-sync (base: master @ 572099d)
Worktree: /workspace/.git/build-it-worktrees/009-docs-sync

## Objective

PRs #2-#9 changed most of SPL's public behaviour (PHP 8.4, prefixed routes, typed CLI
exit codes, HttpResponse, DSN forms, env parsing, error handling) but the docs still
describe the old library. When done, AGENTS.md is a much shorter, accurate technical
reference for agents building apps on SPL, README.md is accurate and has no `TODO`
sections, CONTRIBUTING.md describes the current tooling, and every PHP example in
AGENTS.md and README.md runs against the current code. The PHPStan baseline only holds
errors that still occur and the `phpstan-baseline` script gets `--memory-limit=1G`.

## Context

- The user's brief: sync AGENTS.md with the code and trim it to well under half its
  current size (38,008 bytes), keeping the Rules, requirements, configuration,
  architecture, file structure (now with src/HttpResponse.php) and an API section per
  class; fill README's TODO sections and fix its wrong statements while keeping the
  author's informal voice; correct CONTRIBUTING.md; regenerate the PHPStan baseline and
  add `--memory-limit=1G` to `phpstan-baseline`. Docs-only: no changes in src/.
- Source material: /tmp/docs-notes.md (consolidated change notes from PRs #2-#9),
  plans/done/001-008, and the PR bodies' Breaking changes sections. src/ is the source
  of truth; discrepancies between the notes and the code are recorded under Risks and
  in the final report.
- Discovery facts:
  - `SPL::render()` reads only `twig.template_path` (default `SPL_ROOT/templates`) and
    `twig.cache` (default false); `debug` is SPL_DEBUG and `auto_reload` is hard-coded
    true (src/SPL.php:135-153). AGENTS.md's `auto_reload` config key is never read.
  - `SPL::run()` already catches every Throwable and calls `SPL::error()`
    (src/SPL.php:160-180), so AGENTS.md's try/catch around `SPL::run()` in cli.php is
    dead code.
  - `App::handle()` passes 5xx exceptions to `SPL::error()`, which renders src/error.php
    (always status 500) and exits; 4xx WebExceptions become `<h1>message</h1>` HTML
    responses with their status (src/web/App.php:51-75, src/web/Response.php:122-131).
  - `Random::string()` uses mt_rand() and is not cryptographically secure
    (src/Random.php:38); AGENTS.md uses it for a password.
  - `Connection::quoteIdentifier()` uses backticks for MySQL and double quotes for every
    other driver; its docblock wrongly says SQL Server uses `[...]`
    (src/database/Connection.php:533-559).
  - Regenerating the baseline without the baseline include reports exactly the 5
    errors already in phpstan-baseline.neon (Config.php:114, Debug.php:250, 269, 344,
    App.php:101); `phpstan analyse --generate-baseline` produces a byte-identical file.
    So no entries are unmatched today (they were removed in #3 and #6).
  - No subagent tool is available in this session, so the plan and code reviews are
    self-conducted as separate passes following references/PLAN-REVIEW.md and
    references/CODE-REVIEW.md.

## Baseline

- Check commands: `composer check` (cs-check, phpstan, test)
- Setup: `composer install`
- Setup leftovers: none (vendor/ and .phpunit.cache/ are gitignored)
- Failing before this work: none (`composer check`: cs 0 fixable, PHPStan 0 errors,
  PHPUnit OK 404 tests, 1055 assertions)
- Not included: the user's untracked `prompts/` directory (unrelated)
