# 009 — Sync AGENTS.md, README.md and CONTRIBUTING.md with the code

Status: done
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

## Decisions

| #   | Decision | Chosen | Rejected | Why | Source |
|-----|----------|--------|----------|-----|--------|
| D1  | Scope | AGENTS.md, README.md, CONTRIBUTING.md, phpstan-baseline.neon and the `phpstan-baseline` composer script; nothing in src/, tests/, specs/, prompts/ | Fixing code bugs found on the way; a CHANGELOG | Docs-only PR as briefed | user |
| D2  | Truth when notes and code disagree | Document the code; list the discrepancy | Follow the notes | Brief: src/ is the source of truth | user |
| D3  | Code bugs found while verifying | Document current behaviour; add to Follow-ups | Fix in this PR | Brief: no src/ changes | user |
| D4  | How examples are verified | Throwaway app under /tmp run with `php -S` + curl and `php cli.php`, plus linting/running standalone snippets; deleted afterwards | Reading the examples only | Brief | user |
| D5  | AGENTS.md trimming | Keep Rules, requirements/installation, configuration, architecture, file structure and an API section per class; replace the multi-file example app (incl. the HTML/CSS template) with short focused examples | Keep the long example app | Brief | user |
| D6  | Reviews | Self-conducted plan and code reviews as separate passes, stated in the plan and PR body | Skip reviews | No subagent tool in this session; brief allows self-review | user |
| D7  | AGENTS.md size budget | At most 17,700 bytes (46.6% of 38,008); was 16,000 before M1, see Deviations | Exactly half (19,004); 16,000 | "Well under half" while keeping a full signature block per class and every behaviour the brief lists | self |
| D8  | API section format | Per class: one signature block copied from src/ plus bullets only for non-obvious behaviour (defaults, errors, edge cases); examples only where usage isn't obvious from the signature | Signatures plus a usage example per class (today's format) | The per-class examples are most of today's size and mostly restate the signatures | self |
| D9  | Keeping the verified app identical to the docs | The harness extracts the app files from AGENTS.md code blocks whose first comment line names the file (`// config/routes.php`, `# .env`) | Hand-copying the examples into /tmp | A hand copy can silently drift from the text being verified | self |
| D10 | Http examples | Run against a local `php -S` echo server on port 8301 | Real external URLs (api.example.com) | Docs keep example.com URLs; the runner substitutes the local base URL so nothing leaves the container | self |
| D11 | A permanent docs test in tests/ | No; verification scripts live in /tmp and are deleted, results recorded here | tests/DocsTest.php that lints README/AGENTS snippets | Brief limits the PR to docs plus the baseline/script; listed as a Follow-up | self |
| D12 | Known limitations | A short "Known limitations" list in AGENTS.md (routing first-match/405, WebException with an unlisted status, X-Forwarded-For trust, DSN error message containing the password, Random::string not secure) | Leave them out | Each is something an agent would otherwise build on wrongly | self |
| D13 | Internal APIs | Not documented: `@internal` methods (Log::isErrorLog/usesErrorLog, SPL::handleError/handleException/handleShutdown) and protected CLI internals; App's protected extension points get one line | Document everything public | They are marked internal in src/ | self |
| D14 | README depth | Short sections in the author's voice with one small example each, linking to AGENTS.md for the full API | Duplicating AGENTS.md's API detail | Brief: keep it concise | self |
| D15 | CONTRIBUTING's "add an ignore comment" advice | Replace with "fix it; don't add ignores or baseline entries" and keep `phpstan-fix` only if it still runs | Keep the advice | Contradicts the no-new-ignores rule from #2 | self |

## Requirements

- MUST keep AGENTS.md at or under 17,700 bytes.
  - AC: `wc -c AGENTS.md` <= 17700.
- MUST give AGENTS.md these sections: Rules, Requirements and installation,
  Configuration (env vars and constants), Architecture, File structure (listing
  src/HttpResponse.php), API (one subsection each for SPL, helpers d/dd/env, CLI, Log,
  DB, database\Connection, Random, Str, Http, HttpResponse, util\Config, util\Env,
  util\Debug, util\Timer, web\App, web\Request, web\Response, web\WebException), Known
  limitations.
  - AC: the harness's heading check finds every one.
- MUST make every method signature shown in AGENTS.md match src/, and show every public
  non-internal method of each documented class.
  - AC: the harness's signature check reports 0 documented signatures missing from src/
    and 0 public src/ methods (excluding `@internal`, `__construct` of non-instantiable
    classes, and `__call`/`__callStatic`) missing from AGENTS.md.
- MUST remove the drifted claims from all three docs.
  - AC: `rg -n "PHP 8\.0|8\.1|xssClean|503|file: =|allowed =|auto_reload|twig\.templates|'/' =>|'/api|function\(\$options, \$args\)" AGENTS.md README.md CONTRIBUTING.md` finds nothing (each hit is checked by hand; a hit that is correct in context, e.g. a status-code list, is recorded).
- MUST make the AGENTS.md example app work as documented.
  - AC: with the extracted .env, config/config.php, config/routes.php, config/commands.php,
    templates file, public/index.php and cli.php: `GET /` returns 200 HTML rendered by
    Twig; `HEAD /` returns 200 with no body; a JSON route returns 200 application/json;
    `POST` with a JSON body creates a row and returns 201; a named-param route returns the
    row; a missing row returns 404; invalid JSON returns 400; a null-returning DELETE
    returns 204; an unprefixed path returns 404 and a wrong method 405;
    `php cli.php` prints the built-in help (exit 0); a typed handler returning 1 exits 1;
    an unknown command exits 1 with the error on STDERR only.
- MUST make every PHP example in AGENTS.md and README.md valid and correct.
  - AC: every ```php block lints with `php -l`; the snippet runner executes the standalone
    examples (Str, Random, Env, Config, Log, DB on SQLite, Http against the local server,
    Response cookies, Timer) and asserts each documented result; it exits 0.
- MUST leave README.md with no `TODO`, with Database, HTTP Requests, Strings, Web routing
  and Configuration sections, the CLI section in the new commands.php format with the
  exit-code rule, and the What/Why/How sections' text unchanged except the PHP version.
  - AC: `rg TODO README.md` empty; heading check; `git diff` of the Why/How lines empty.
- MUST make CONTRIBUTING.md name only commands that exist and describe the current rules
  (PHPStan level 8 + strict rules, no new ignores/baseline entries, php-cs-fixer on src/
  and tests/) and the test conventions.
  - AC: every `composer <x>` it names is a key of composer.json `scripts`; it has a
    Testing section covering the conventions in /tmp/docs-notes.md "Platform and tooling".
- MUST add `--memory-limit=1G` to the `phpstan-baseline` script and leave the baseline
  holding exactly the errors that still occur.
  - AC: `composer phpstan-baseline` prints "Baseline generated with 5 errors";
    `composer phpstan` reports no errors.
- MUST NOT change src/, tests/, specs/ or prompts/.
  - AC: `git diff --stat 572099d...HEAD -- src tests specs prompts` is empty.
- MUST pass `composer check`.
  - AC: exit 0.

Out of scope: code fixes, specs/, prompts/, plans other than this one, CHANGELOG,
.gitattributes, other PHPStan settings.

## Design

### Overview

Rewrite AGENTS.md from the code outward (signatures copied from src/, behaviour bullets
from the code and the notes), then update README.md and CONTRIBUTING.md, then the
composer script. A throwaway harness in /tmp/spl-docs-verify proves the docs: it
extracts code blocks from the docs, lints them, builds and runs the example app, runs the
snippets with assertions, and cross-checks signatures against src/.

### Code structure (all outside the repo, deleted at the end)

- `/tmp/spl-docs-verify/verify.py` (new): `extract` (writes every ```php block of
  AGENTS.md/README.md to `snippets/<doc>-<n>.php`, prefixing `<?php` when missing, and
  writes blocks whose first comment names a path into `app/<path>`), `lint` (`php -l`
  each snippet), `headings`, `signatures` (normalised `public ... function` lines in
  AGENTS.md vs src/), `stale` (the rg check).
- `/tmp/spl-docs-verify/app/vendor` -> symlink to the worktree's vendor/, so the
  documented `require __DIR__ . '/../vendor/autoload.php'` loads the worktree's src/.
- `/tmp/spl-docs-verify/app.sh` (new): starts `php -S 127.0.0.1:8300 -t public`, runs the
  curl and CLI scenarios with expected status/exit codes, stops the server.
- `/tmp/spl-docs-verify/snippets.php` (new): the standalone examples, with assertions on
  documented results; Http calls go to a `php -S 127.0.0.1:8301` echo router.

### Non-functional

- Security wording the docs must carry (checked in the `risk` review): production must
  set `APP_ENV=production` or `APP_DEBUG=false` (debug is on by default and shows traces);
  `getSourceIP()` trusts X-Forwarded-For; DSN errors can include the password; never log
  or echo DB_DSN; `Random::string()` is not for secrets; use Twig autoescaping or
  `htmlspecialchars()` (xssClean is gone); `rawExec()` never with user input.

## Milestones

### [x] M1 — Rewrite AGENTS.md and verify its examples

- **Approach:** Write AGENTS.md fresh in the existing section order (Rules,
  Requirements and installation, Configuration, Architecture, File structure, API,
  Examples, Known limitations). Copy signatures from src/ per D8. Examples: a minimal
  app (.env, config/config.php, config/routes.php with GET/HEAD, named params, JSON
  body, 201 via Response::json, null -> 204, WebException, config/commands.php with a
  typed handler, public/index.php and cli.php entry points, one Twig template a few lines
  long). Build the harness (Design) and run it. ⚠️ The app uses SQLite
  `sqlite://localhost/var/app.db` relative to SPL_ROOT; the `var/` directory must exist
  (PDO does not create directories), so the docs must say so or use a path that exists.
  The users table is created by a documented `db:init` command (`DB::rawExec()` DDL), so
  the CLI example also sets up the web example.
- **Test seam:** the docs' public surface: extracted files run via `php -S`/`php cli.php`,
  snippets via `php snippets.php`, signatures vs src/.
- **Edge cases:** an example that fails → fix the doc, never the code (D3); a failure
  caused by a code bug → document the behaviour and add a Follow-up.
- **Deliverable:** AGENTS.md <= 17,700 bytes, accurate, with a verified example app.
- **Verify:** `python3 /tmp/spl-docs-verify/verify.py all AGENTS.md` exits 0 (extract,
  lint, headings, signatures, stale); `bash /tmp/spl-docs-verify/app-agents.sh` prints all
  scenarios PASS; `python3 /tmp/spl-docs-verify/run-snippets.py AGENTS.md` and
  `php /tmp/spl-docs-verify/asserts.php` exit 0; `wc -c AGENTS.md` <= 17700.
- **Outcome:** AGENTS.md rewritten: 38,008 -> 17,645 bytes. Signatures were generated by
  reflection (`/tmp/spl-docs-verify/sigs.php`) and shared ones collapsed as `a|b(...)`.
  The example app is .env + templates/home.twig + config/routes.php +
  config/commands.php + public/index.php + cli.php (config/config.php dropped from the
  example to save space; the config keys are in Configuration). Evidence:
  `verify.py all AGENTS.md`: 6 app files + 1 snippet extracted, lint 5/5, stale 0,
  headings none missing, signatures 0 problems (a mutation test with a wrong default and
  a removed method reported 3 problems, so the check can fail); `app-agents.sh`: 18/18
  PASS (help, db:init, GET / via Twig, HEAD, POST 201, invalid JSON 400, missing field
  400, named param 200, 404, PUT 405, unknown path 404, typed exit 0/1, DELETE 204 with no
  content-type, unknown command on STDERR exit 1, documented curl 201, no PHP warnings in
  the server log); `run-snippets.py AGENTS.md`: 1/1 (Http against a local echo server);
  `asserts.php`: 90 behavioural claims PASS (Str, Random, d()/dd(), SPL_DEBUG rules, debug
  warnings fatal, env format, Config, Log, Connection/SQLite DSNs/binding, Request,
  Response, CLI, Http). "getDSN() includes the password" is from code reading only
  (src/database/Connection.php:115-123, 239-241): no MySQL server here.

### [x] M2 — Update README.md and verify its examples

- **Approach:** Keep What/Why/How verbatim (PHP version line excepted). Fix the error page
  status (500), Log::message and Random syntax, the SPL_DEBUG rules, and the CLI section
  (commands.php array format, built-in help, typed exit codes). Fill Database, HTTP
  Requests and Strings with one short example each; add short Web routing and
  Configuration sections; link to AGENTS.md for the full API (D14).
- **Test seam:** README's php blocks through the same harness; README's routes.php and
  commands.php blocks carry the same path comments, so `app.sh README.md` builds a second
  app from them and runs the matching scenarios (a GET route, a named param, help, a
  typed exit code).
- **Deliverable:** README.md with no TODO and working examples.
- **Verify:** `python3 /tmp/spl-docs-verify/verify.py all README.md` exits 0; README
  examples added to snippets.php pass; `rg TODO README.md` empty.
- **Outcome:** README.md 5,242 -> 10,667 bytes, with new Configuration, Web Routing,
  Database, HTTP Requests and Strings sections and the CLI section in the commands.php
  format with the typed-return exit-code rule; What/Why/How unchanged except `PHP 8.4+`.
  Resumed after an interruption: the uncommitted README edits were kept and verified before
  committing. Evidence: `verify.py all README.md`: 6 app files + 14 snippets, lint 19/19,
  stale 0; `app-readme.sh`: 19/19 PASS (README app: GET/HEAD/JSON/named param/POST JSON/
  broken JSON 400/405/403/404, CLI hello exit 0/1, help, unknown command on STDERR exit 1;
  ad-hoc error app: prod 500 generic page, error logged to SPL_ROOT/var/app.log, 418 -> 500,
  prod warnings not fatal, dev debug page escaped, dev warnings fatal);
  `run-snippets.py README.md`: 14/14; `asserts.php`: 0 failed; `rg TODO README.md` empty.
  Verification found the non-debug error page still puts the exception class in `<title>`
  (src/error.php:53): documented in README and AGENTS.md (17,671 bytes) and listed as a
  Follow-up. The `select()` EOF-without-default exception is now mentioned too.

### [x] M3 — Update CONTRIBUTING.md and the PHPStan baseline script

- **Approach:** Rewrite setup/commands (`composer install`, `composer test`,
  `composer check`, cs-check/cs-fix over src/ and tests/, phpstan level 8 + strict and
  deprecation rules, no new ignores or baseline entries), add a Testing section from the
  notes' "Platform and tooling" conventions, drop the ignore-comment advice (D15). Add
  `--memory-limit=1G` to `phpstan-baseline` in composer.json and run it.
- **Test seam:** composer scripts.
- **Deliverable:** accurate CONTRIBUTING.md; baseline script that runs with 1G.
- **Verify:** `composer phpstan-baseline` prints "Baseline generated with 5 errors" and
  `git diff phpstan-baseline.neon` is empty or regenerated only; `composer check` exits 0;
  every `composer <x>` in CONTRIBUTING.md exists in composer.json.
- **Outcome:** CONTRIBUTING.md 2,337 -> 2,818 bytes: setup (PHP 8.4 + extensions,
  `composer install`, `composer check`), PHP-CS-Fixer over src/ and tests/, PHPStan level 8
  + strict + deprecation rules with the no-ignores/no-baseline-entries rule, and a Testing
  section with the notes' conventions (each checked against tests/: 17/17 test classes final
  in `spl\tests\`, EnvTest tearDown cleans `SPL_TEST_*`). The ignore-comment advice and the
  TOC links to nonexistent PR/Release sections are gone. `phpstan-fix` still runs but its
  embedded config lacks `dynamicConstantNames: SPL_CLI`, so it lists 7 errors (2 false
  positives in src/SPL.php); documented in one line and listed as a Follow-up. Evidence:
  `composer validate` OK; `composer phpstan-baseline`: "Baseline generated with 5 errors",
  `git diff phpstan-baseline.neon` empty; `composer phpstan`: No errors;
  `composer test -- --filter StrTest` OK; every `composer <x>` named exists in `scripts`;
  `composer check` exit 0 (404 tests).

## Deviations

- M1: AGENTS.md budget raised from 16,000 to 17,700 bytes (D7). With full signature
  blocks and the behaviours the brief lists (env format, error handling, routing rules,
  DSN forms, CLI exit codes) the tightest accurate version was 17,645 bytes; shared
  signatures were collapsed (`a|b(...)`) rather than dropping content. Scope unchanged.
- M2: AGENTS.md touched again (one Architecture bullet) to document the error-page title
  found while verifying README; still within D7's budget.
- M1: the harness scripts are `app-agents.sh`, `run-snippets.py` (+ `echo-router.php`) and
  `asserts.php` instead of the planned `app.sh`/`snippets.php`; same checks.

## Risks

- /tmp/docs-notes.md item "Platform and tooling"/brief item 4 says several baseline
  entries are unmatched; the code shows all 5 still occur, so the regenerated baseline is
  identical. Reported as a discrepancy.
- Some behaviour (Postgres/MySQL/SQL Server DSNs, real HTTPS, Windows paths) can't be run
  here; those statements are checked against the code only.
- The ~73 leftover `/tmp/spl*` 0-byte files (dated before this resume) are not from the test
  suite: a `composer test` run adds no `/tmp/spl*` entries (before/after listing). They come
  from this build's own throwaway harness (`/tmp/spl-docs-verify/asserts.php` `child()`
  used `tempnam('/tmp', 'spl') . '.php'` and only removed the `.php` file), 19 per run. The
  harness was fixed on resume; the older entries were left in place as briefed; the 19
  from this session's first run were removed with the harness.

## Review

- Plan review: 1 pass, self-conducted (no subagent tool) against references/PLAN-REVIEW.md.
  ⚠️ M1 had no step creating the users table the routes use: added a `db:init` command.
  ℹ️ README's routes/commands examples weren't run by any Verify: M2 now builds a second
  app from them. ℹ️ The stale-claims regex (`8\.1`, `503`) can hit correct text:
  kept, every hit is checked by hand. No ❌, so no second pass.
- Code review: 1 round, self-conducted (no subagent tool) as two separate passes against
  references/CODE-REVIEW.md, scope 572099d...HEAD (AGENTS.md, README.md, CONTRIBUTING.md,
  composer.json, this plan).
  - `general` (docs vs code): re-checked against src/ the claims not already covered by
    asserts.php: same-regex routes share one entry (App.php:208-231, so the example's
    GET/DELETE pair works), `error()` exits unless `$exit` is 0 (SPL.php:218), body is
    `$_POST` else raw input (Request.php:55-58), Config `has()` is not-null (Config.php:75),
    getInfo() clones the DSN incl. password (Connection.php:584), Response magic getters
    (Response.php:179-184), CLI token list (CLI.php:70-104), `SPL_START_TIME`
    (bootstrap.php:18), `APP_LOG_LEVEL` default INFO (Log.php:174). ℹ️ README said EOF gives
    the default for every prompt; `select()` without a default throws: fixed (M2). No ❌/⚠️.
  - `risk`: debug-on-by-default warning present in README and AGENTS Rules; X-Forwarded-For
    forgery and `Random::string()` caveats present in AGENTS; Twig/`htmlspecialchars()` advice
    present. ⚠️ README's Database section didn't say the DSN (and the malformed-DSN error)
    carry the password, though `SPL::error()` logs that error: fixed with one line.
    ℹ️ README's SQLite `var/app.db` didn't say the directory must exist (PDO fails): fixed.
    ℹ️ The AGENTS example app's DELETE route has no auth: rejected, it's a local prototype
    example as before and the docs don't claim auth; adding it would exceed D7.
  - The stale-claims rg has one hit, AGENTS.md:181 `allowed = '...'`: the correct
    `Random::string()` signature default, kept.
  - Spec check: every MUST traced to its AC evidence in M1-M3 Outcomes and the final run
    below; `git diff --stat 572099d...HEAD -- src tests specs prompts` empty.
  - Final run after the fixes: `verify.py all` README/AGENTS exit 0; app-readme 19/19,
    app-agents 18/18; snippets 14/14 + 1/1; asserts 0 failed; `composer check` exit 0
    (404 tests). README.md is now 10,797 bytes.
- Merge risk: Low: docs plus a composer script flag; the worst case is a doc statement
  that's wrong for an untestable driver (MySQL/Postgres/SQL Server), which is easy to
  notice and fix, and `composer phpstan-baseline` was run with the new flag.

## Outcome

PR: https://github.com/simon-downes/spl/pull/10
CI: none (no CI checks run on this repo)

## Follow-ups

- A permanent test that lints the PHP blocks in README.md and AGENTS.md (D11).
- src/error.php:53 puts the exception class name in the error page `<title>` even when
  debug is off (the body is generic). Show a generic title outside debug.
- phpstan-fix.php embeds its own copy of the PHPStan config, which has drifted from
  phpstan.neon (no `dynamicConstantNames: SPL_CLI`), so it reports 2 false positives in
  src/SPL.php. Build its temporary config from phpstan.neon instead.
