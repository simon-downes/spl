# SPL (Simon's PHP/Prototyping Library): AI agent reference

> **For AI agents.** Humans should read README.md.

SPL is a small PHP 8.4 library for prototypes: env/config, error handling, logging, PDO,
an HTTP client, a regex router, CLI helpers and string utilities. Simplicity over coverage.

## Rules

1. Call `SPL::init()` (or `SPL::run()`, which calls it) before using SPL's config, templates or paths.
2. In production set `APP_ENV=production` or `APP_DEBUG=false`. Debug is **on** when neither
   is set: error pages show traces and every warning, notice or deprecation throws.
3. Use `d()`/`dd()` (not `var_dump()`/`print_r()`), the `Log::<level>()` methods, and `env()` for env vars.
4. Set `DB_DSN` with reserved characters percent-encoded; never log, echo or dump it.
5. Web handlers throw `WebException` for 4xx; let other exceptions propagate (logged, 500 page).
6. Don't instantiate the static classes (`SPL`, `CLI`, `DB`, `Env`, `Http`, `Log`, `Str`, `Timer`).
7. Route keys need a method prefix: `'GET:/users'`, never `'/users'`.
8. CLI handlers declare `: int` or `: ?int` and `return 1;` on failure; don't `exit()`.
9. Escape output (Twig autoescapes; else `htmlspecialchars()`). Bind SQL values as parameters.
10. Follow the existing patterns when extending the library.

## Requirements and installation

PHP ^8.4 with ext-pdo (plus your driver), ext-mbstring and ext-curl; installs twig/twig ^3.31.1.

```bash
composer require simon-downes/spl
```

## Configuration

| Variable | Meaning | Default |
|----------|---------|---------|
| `APP_ENV` | Starting with `prod` (any case) turns debug off if `APP_DEBUG` is unset/empty | `dev` |
| `APP_DEBUG` | `true`/`false` sets debug; any other non-empty value turns it off | unset |
| `APP_LOG_FILE` | Log file, relative to `SPL_ROOT`; empty or `php` means `error_log()` | `error_log()` |
| `APP_LOG_LEVEL` | `DEBUG`, `INFO`, `WARNING`, `ERROR` or `CRITICAL` | `INFO` |
| `DB_DSN` | Connection URL for `DB` | none |
| `NO_COLOR` | Non-empty disables CLI colours (read with `getenv()`, not from `.env`) | unset |

Constants: `SPL_CLI` (true for the `cli`/`phpdbg` SAPIs, false under `php -S`/FPM/CGI),
`SPL_REQUEST_ID` (8 hex chars) and `SPL_START_TIME` come from the autoloader; `init()`
defines `SPL_ROOT` (real path of its directory, or the cwd) and `SPL_DEBUG`.

App files: `.env`, `config/config.php` (returns an array), `config/routes.php`,
`config/commands.php`, `templates/`. `SPL::render()` reads only the config keys
`twig.template_path` (default `SPL_ROOT . '/templates'`) and `twig.cache` (directory or `false`).

`.env`: `KEY=value` lines (optional `export `); `#` lines are comments; variables already
set win. `'single'` quotes are literal; other values expand `${VAR}` (undefined throws);
no escapes. Unquoted, ` #` starts a comment (`C=#fff` is kept). Values go into `$_ENV`, not `putenv()`.

## Architecture

- Static utility classes; `DB` is a facade over a lazily created `Connection`.
- `SPL::run($root)`: `init()`, then `CLI::handle($argv)` in the CLI or
  `App::handle(Request::fromGlobals())`; any `Throwable` goes to `SPL::error()`.
- `init()` registers an exception handler (`SPL::error()`, exit 1), a shutdown handler for
  fatal errors (exit 255) and, in debug mode only, an error handler that throws
  `ErrorException` for warnings, notices and deprecations not suppressed with `@`.
- `SPL::error()` logs the trace at `ERROR`, then shows a 500 error page (outside debug a
  generic "Internal Server Error" page with nothing from the exception) or, in the CLI,
  writes the trace to STDERR.

## File structure

```
src/
├── bootstrap.php   constants, d(), dd(), env()
├── CLI.php  DB.php  Http.php  HttpResponse.php  Log.php  Random.php  SPL.php  Str.php
├── error.php       error page
├── database/Connection.php
├── util/Config.php  Debug.php  Env.php  Timer.php
└── web/App.php  Request.php  Response.php  WebException.php
```

## API

Signatures as in src/ with short class names. `(static)` after a class means every method is
static; `a|b(...)` means each name has that signature.

### SPL and helpers

```
spl\SPL (static)
init(string $directory = '', bool $load_env = true): void
config(string $key, mixed $default = null): mixed
dump(mixed $var): void
render(string $template, array $context = []): string
run(string $directory): void
error(Throwable $error, int $exit = 1): void
makeTimestamp(DateTimeInterface|string|int $time): int
```

```
functions
d|dd(mixed ...$vars): void
env(string $var, mixed $default = null): mixed
```

- `config()` takes dot keys (`'twig.cache'`). `error()` exits with `$exit` unless it's 0.
- `d()`/`dd()` print only when `SPL_DEBUG` is true, e.g. `int(1)`, `string(3) "abc"`,
  `string(2; UTF-8) "é"`. `dd()` then exits 2 (sending `text/plain` on the web).

### CLI

```
spl\CLI (static)
parseArgs(array $argv): array
hasOption(string $name): bool
getOption(string $name, mixed $default = null): mixed
getArgs(): array
print|println(string $text): void
prompt(string $prompt, string $default = ''): string
confirm(string $prompt, bool $default = true): bool
select(string $prompt, array $options, mixed $default = null): mixed
handle(array $argv): never
```

- `parseArgs()`: `-ab` sets `a` and `b`, `--x` is true, `--x=v` is `'v'`; the rest are `getArgs()`.
- Tokens (`[red]`, `[bright_green]`, `[bg_blue]`, `[bold]`, `[reset]`...) become ANSI codes
  on a terminal and are stripped otherwise.
- `prompt()`, `confirm()` and `select()` return the default on empty input or EOF
  (`select()` with no default throws at EOF); `select()` returns the key as a string.
- `handle()` runs `handler($options, $args)` for the first argument (default `help`) from
  `config/commands.php` and exits. Entries are `'name' => ['description' => string,
  'handler' => callable]`; invalid entries or numeric names throw before anything runs.
  Only an `int`/`?int` return type sets the exit code (null is 0; outside 0-255 throws);
  other handlers exit 0. `help` is built in unless you define it. An unknown command
  prints `Error: Unknown command '<name>'` to STDERR and exits 1; an exception exits 1.

### Log

```
spl\Log (static)
message(string $message, string $level = 'INFO', string $file = ''): void
debug|info|warning|error|critical(string $message, string $file = ''): void
setFile(?string $file): void
```

- Writes `2025-01-31 12:00:00 1a2b3c4d [INFO] message` lines at or above `APP_LOG_LEVEL`
  to `$file`, else `setFile()` (set by `init()`), else `APP_LOG_FILE`; `''`/`php` is `error_log()`.

### DB and database\Connection

`DB` creates `new Connection(env('DB_DSN'))` on first use and forwards every method below but the constructor.

```
spl\database\Connection
__construct(string $url)
reconnect(): void
getDSN(): stdClass
prepare(PDOStatement|string $statement): PDOStatement
query(PDOStatement|string $statement, array $params = []): PDOStatement
execute(PDOStatement|string $statement, array $params = []): int
getAll|getAllMulti|getAssoc|getAssocMulti|getRow|getCol(PDOStatement|string $statement, array $params = []): array
getOne(PDOStatement|string $statement, array $params = []): mixed
rawExec(string $sql): int
begin|commit|rollback|inTransaction(): bool
insertId(string $name = ''): string
quote(mixed $value, int $type = PDO::PARAM_STR): string
quoteIdentifier(string $name): string
getLastError(): array
getInfo(): array
```

- URL: `mysql|pgsql|sqlsrv://user:pass@host:port/db`, host required. Percent-encode
  reserved characters (`p%2Fss`); `+` is literal.
- SQLite: `sqlite:///abs/app.db` is absolute, `sqlite://localhost/rel/app.db` is relative
  to `SPL_ROOT`, `sqlite://localhost/:memory:` is in memory. The directory must exist.
- Errors throw `PDOException`; rows are associative arrays. `$params` is a list for `?` or
  keyed by name for `:name`, bound by PHP type (null, bool, int, else string).
- No row: `getRow()` returns `[]`, `getOne()` `null`. `execute()` returns affected rows.
  `getAssoc()` keys rows by the first column, `getAssocMulti()` by the first two.
- `getDSN()` and `getInfo()` include the password.
- A URL that `parse_url()` rejects throws `Invalid database configuration: <url>` with the
  password masked (`mysql://user:<password>@host/db`; without an `@`, everything after the
  first `:` past `scheme://`). The URL parameters of `Connection::__construct()`,
  `Str::parseURL()` and `Str::buildURL()`, and the `.env` value parsing in `Env`, are
  `#[\SensitiveParameter]`, so trace arguments are redacted.

### Random and Str

```
spl\Random (static)
hex(int $length = 40): string
string(int $length, string $allowed = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ'): string
```

`hex()` uses `random_bytes()` (odd lengths throw). `string()` uses `mt_rand()`: **not** for tokens or passwords.

```
spl\Str (static)
parseURL(string $url, array $defaults = []): ?array
buildURL(array $parts, bool $show_pw = false): string
uncamelise|slugify|removeAccents|stripControlChars|normaliseLineEndings|pluralise|singularise(string $str): string
ordinal(int $n): string
sizeFormat(int $bytes, int $precision): string
seconds(string $str): int
date|datetime(DateTimeInterface|string|int $time = ''): string
```

- `parseURL()` returns decoded `scheme`, `host`, `port`, `user`, `pass`, `path` and a
  `query` array (or null); `buildURL()` masks the password unless `$show_pw`.
- `uncamelise('helloWorld Foo-Bar')` is `'hello_world_foo_bar'`; `slugify('Hello World!')`
  `'hello-world'`; `seconds('1h 30m')` `5400`; `date()`/`datetime()` give `Y-m-d`/`Y-m-d H:i:s`.

### Http and HttpResponse

```
spl\Http (static)
get|head|delete|options(string $url, array $headers = [], array $options = []): HttpResponse
post|put(string $url, array $headers = [], array|string $body = '', array $options = []): HttpResponse
request(string $method, string $url, array $headers = [], array|string $body = '', array $options = []): HttpResponse
parse_headers(array|string $headers): array
parse_status_line(string $status_line): array
```

```
spl\HttpResponse
__construct(string $http_version, int $status_code, string $status_message, array $headers, string $body)
ok(): bool
json(): mixed
```

- `$headers` is a list of `'Name: value'` strings; an array `$body` is sent as multipart/form-data.
- `$options`: `connect_timeout` (seconds, default 10), `timeout` (default 30; 0 = none),
  `follow_redirects` (default false; max 5 hops), `json` (sent as a JSON body; not with `$body`).
- 4xx/5xx don't throw; transport failures throw `RuntimeException` (code = cURL errno).
- `HttpResponse` has readonly `http_version`, `status_code`, `status_message`, `headers`
  (lowercase keys) and raw `body`; `ok()` is 2xx; `json()` decodes to arrays or throws.

```php
use spl\Http;

$response = Http::post('https://api.example.com/users', options: ['json' => ['name' => 'Ann'], 'timeout' => 5]);
$user = $response->ok() ? $response->json() : throw new RuntimeException("HTTP {$response->status_code}");
```

### util\Config, util\Env, util\Debug, util\Timer

```
spl\util\Config
static load|safeLoad(string $file): static
__construct(array $data = [])
has(string|int $key): bool
all(): array
get(string|int $key, mixed $default = null): mixed
```

```
spl\util\Env (static)
all(): array
get(string $var, mixed $default = null): mixed
load|safeLoad(string $file): void
```

```
spl\util\Debug
__construct()
toString(mixed $var): string
```

```
spl\util\Timer (static)
requestTime(): float
start(string $label = 'start'): void
stop(string $label = 'stop'): void
reset(): void
mark(string $label): void
isRunning(): bool
getElapsed|getTotalElapsed(): float
getMarks(): array
```

- `load()` throws for an unreadable file; `safeLoad()` doesn't. A config file returns an
  array; `get()` takes dot keys and `has()` means not null.
- `Env::get()` strips one pair of surrounding quotes, then converts `true`/`false`/`null`
  (any case); unset returns `$default`.
- `Debug::toString()` is the `d()` format (public `get<Type>()` methods do one type each).

### web\App

```
spl\web\App (static)
handle(Request $request): void
```

- Routes come from `config/routes.php`: keys are `METHODS:regex` (`GET`, `GET|POST` or
  `(GET|POST)`, upper case); other keys throw, giving a 500.
- The regex must match the whole path (no query string). The **first** matching regex wins
  (other methods on it give 405), so use one regex string for all methods on a path. No match is a 404.
- GET routes also answer HEAD (headers only) unless there is a HEAD handler.
- Handlers (callables or invokable class names) get `(Request $request, ...$captures)`:
  unnamed groups by position, or only the named groups (`(?<id>\d+)`) as named arguments.
- Return a string (200 HTML), array or `JsonSerializable` (200 JSON), `Response`, or null
  (204); anything else is a 500. A 4xx `WebException` becomes that status with body
  `<h1>message</h1>`; one whose code isn't a known status (e.g. 418) becomes a 500 and, like
  other exceptions, goes to `SPL::error()`.

### web\Request

```
spl\web\Request
static fromGlobals(): static
__construct(string $method, string $host, string $path, array $query = [], mixed $body = '', array $headers = [], array $cookies = [], string $client_ip = '', array $attributes = [])
getHost|getMethod|getPath|getSourceIP(): string
lookup(string $k, mixed $default = null): mixed
getBody(): mixed
getHeader|getCookie(string $name): string
getAttribute(string $name, mixed $default = null): mixed
setAttribute(string $name, mixed $value): void
```

- The body is `$_POST`, or the raw input if that's empty. Missing headers/cookies are `''`.
- `getBody()` decodes an `application/json` body to arrays; an empty body stays `''`;
  invalid JSON throws `WebException` 400. `lookup($k)` checks the query, then an array body.
- `getSourceIP()` prefers the first `X-Forwarded-For` entry, which clients can forge.

### web\Response and web\WebException

```
spl\web\Response
static fromThrowable(Throwable $e): static
static redirect(string $url, bool $permanent = false): static
static json(array $data, int $status = 200): static
static html|text(string $body, int $status = 200): static
__construct(int $status, string $body = '', string $content_type = 'text/html')
isRedirect|isServerError(): bool
setStatus(int $code, string $message = ''): static
setBody(string $body, string $content_type = 'text/html', string $charset = 'UTF-8'): static
setHeader(string $name, ?string $value = null): static
setCookie(string $name, ?string $value = null, int $expires = 0, string $path = '/', string $domain = '', bool $secure = false, bool $httponly = true, string $samesite = 'Lax'): static
send(): void
```

```
spl\web\WebException (extends Exception)
static badRequest|unauthorized|forbidden(string $message): static
static notFound(string $path): static
static methodNotAllowed(string $method, string $path): static
__construct(string $message, int $code)
```

- Unknown status codes throw (308, 422, 429 are known). `redirect()` is 302 (301 if permanent).
- `setCookie()`: `$expires` is seconds from now (0 = session); HttpOnly and SameSite=Lax by
  default. Pass `secure: true` on HTTPS.
- Magic getters: `getStatus()`, `getBody()`, `getHeaders()`, `getCookies()`, `getHeader($n)`, `getCookie($n)`.

## Example app

Create `var/` first; PDO won't create it.

```bash
# .env
APP_ENV=dev
APP_LOG_FILE=var/app.log
DB_DSN=sqlite://localhost/var/app.db
```

```twig
{# templates/home.twig #}
<p>{{ count }} users</p>
```

```php
<?php
// config/routes.php
use spl\DB;
use spl\SPL;
use spl\web\Request;
use spl\web\Response;
use spl\web\WebException;

return [
    'GET:/' => fn(Request $request) => SPL::render('home.twig', ['count' => DB::getOne('SELECT COUNT(*) FROM users')]),
    'POST:/api/users' => function (Request $request) {
        $data = $request->getBody();
        if (!is_array($data) || empty($data['name']) || empty($data['email'])) {
            throw WebException::badRequest('name and email are required');
        }
        DB::execute('INSERT INTO users (name, email) VALUES (?, ?)', [$data['name'], $data['email']]);
        return Response::json(['id' => (int) DB::insertId()], 201);
    },
    // same regex for both methods, so they share one route
    'GET:/api/users/(?<id>\d+)' => fn(Request $request, string $id) => DB::getRow('SELECT id, name, email FROM users WHERE id = ?', [(int) $id])
        ?: throw WebException::notFound($request->getPath()),
    'DELETE:/api/users/(?<id>\d+)' => function (Request $request, string $id) {
        DB::execute('DELETE FROM users WHERE id = ?', [(int) $id]);
        return null;
    },
];
```

```php
<?php
// config/commands.php
use spl\CLI;
use spl\DB;

return [
    'db:init' => [
        'description' => 'Create the users table',
        'handler'     => function (array $options, array $args): ?int {
            DB::rawExec('CREATE TABLE IF NOT EXISTS users (id INTEGER PRIMARY KEY, name TEXT NOT NULL, email TEXT NOT NULL)');
            CLI::println('[green]users table ready[reset]');
            return null;
        },
    ],
    'users:show' => [
        'description' => 'Show a user: users:show <id>',
        'handler'     => function (array $options, array $args): int {
            $user = DB::getRow('SELECT * FROM users WHERE id = ?', [(int) ($args[0] ?? 0)]);
            CLI::println($user ? "{$user['id']}: {$user['name']}" : '[red]User not found[reset]');
            return $user ? 0 : 1;
        },
    ],
];
```

```php
<?php
// public/index.php
require __DIR__ . '/../vendor/autoload.php';

spl\SPL::run(dirname(__DIR__));
```

```php
<?php
// cli.php
require __DIR__ . '/vendor/autoload.php';

spl\SPL::run(__DIR__);
```

```bash
php cli.php db:init && php -S localhost:8000 -t public
curl localhost:8000/api/users -H 'Content-Type: application/json' -d '{"name":"Ann","email":"a@example.com"}'  # 201
php cli.php users:show 2; echo $?   # User not found, 1
```

## Known limitations

- No `Allow` header on 405; a HEAD that fails with a 5xx gets the error page body.
