# Simon's PHP/Prototyping Library

## What

My collection of utility classes for prototyping PHP 8.4+ apps.

[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](LICENSE.md)

## Why

Sometimes I just wanna get shit done in the old school hacky way - quick, dirty and fun.

I don't need massive libraries that cover every possibly scenario or use case, just something simple that's Good Enough.

Plus, I like tinkering with code, so get off my lawn! 🤣

## How

You probably shouldn't, it's almost certainly various degrees broken for all sorts of cases (that I don't care about, yet) 🤣

```
composer require simon-downes/spl
```

## Overview

The full API (every class and signature) lives in [AGENTS.md](AGENTS.md); this is the quick tour.

### General

**The following constants are defined automatically:**
- `SPL_CLI` - true when running from the command line (the `cli` or `phpdbg` SAPI), false under `php -S`, FPM etc.
- `SPL_REQUEST_ID` - a random 8-character hex string
- `SPL_START_TIME` - time that the request started, or (if not available) when the autoloader was called


**Initialise the framework for a particular directory and load a `.env` file if it exists:**

```php
SPL::init(directory: getcwd(), load_env: true);
```

> This will set the `SPL_ROOT` and `SPL_DEBUG` constants.
> `SPL_DEBUG` is set based on:
> - the value in the `APP_DEBUG` environment variable, if it's `true` or `false`
> - otherwise (unset or empty) the value of `APP_ENV`: false if it starts with `prod`, true for anything else (including not set at all)
> - false if `APP_DEBUG` is set to anything else
>
> Debug mode is on by default, and in debug mode PHP warnings, notices and deprecations are thrown as exceptions. So set `APP_ENV=production` on anything real.

**Output debug representations of variables:**
```php
$user = ['name' => 'Simon'];

// dump and continue
d($user, 42);

// dump and die after...
dd($user);
```

The above commands will only output something if `SPL_DEBUG` is set to `true`.

When calling `dd()` in non-CLI contexts a `text/plain` content-type header will be sent
if no headers have yet been sent.

**Get the value of an environment variable (or a default):**
```php
$name = env('APP_NAME', 'Default Value');
```

`"true"`, `"false"` and `"null"` come back as `true`, `false` and `null`.

**Show an error message/page:**

```php
try {
    throw new RuntimeException('Something broke');
} catch (Throwable $e) {
    SPL::error($e); // logs it, shows it, then exits with 1
}
```

The error is always logged with a stack trace (see Logging below).

For CLI output, the stack trace is written to STDERR.

For web output, a debug page is shown if `SPL_DEBUG` is `true`, otherwise a generic `500 Internal Server Error` page is shown with nothing from the exception on it.

Once `SPL::init()` has run, uncaught exceptions and fatal errors go through the same thing.

### Configuration

Environment variables come from the real environment or a `.env` file in the app root (real ones win):

```bash
# .env
APP_ENV=dev
APP_LOG_FILE=var/app.log
APP_LOG_LEVEL=INFO
DB_DSN=sqlite://localhost/var/app.db
```

`'single quoted'` values are literal, other values can use `${OTHER_VAR}`, and ` # comments` work at the end of unquoted lines.

Everything else goes in `config/config.php`, which returns an array:

```php
<?php
// config/config.php
return [
    'app'      => ['name' => 'Demo'],
    'database' => ['host' => 'localhost'],
    'twig'     => ['template_path' => SPL_ROOT . '/templates', 'cache' => false],
];
```

```php
$host = SPL::config('database.host', 'localhost');
```

`SPL::render('home.twig', [...])` renders a Twig template from `twig.template_path` (default `templates/`).

### Web Routing

Routes live in `config/routes.php`. Keys are `METHOD:regex` - the method prefix is required (`GET:/`, `GET|POST:/form`):

```php
<?php
// config/routes.php
use spl\SPL;
use spl\web\Request;
use spl\web\WebException;

return [
    'GET:/'                   => fn(Request $request) => '<h1>' . SPL::config('app.name') . '</h1>',
    'GET:/hello/(?<name>\w+)' => fn(Request $request, string $name) => ['hello' => $name],
    'POST:/echo'              => fn(Request $request) => ['you sent' => $request->getBody()],
    'GET:/secret'             => fn(Request $request) => throw WebException::forbidden('Nope'),
];
```

- return a string for HTML, an array for JSON, a `Response` for anything fancy, or `null` for a 204
- named groups like `(?<name>\w+)` arrive as named arguments, plain groups as positional ones
- GET routes answer HEAD too; a wrong method gets a 405, no match a 404
- JSON request bodies are decoded by `$request->getBody()`; broken JSON is a 400

Then point your web server at an entry script:

```php
<?php
// public/index.php
require __DIR__ . '/../vendor/autoload.php';

spl\SPL::run(dirname(__DIR__));
```

### Command Line Interface (CLI)

**Parse command line arguments:**
```php
// Assuming $argv = ['script.php', '-a', '--foo-bar', '-x=value', '--option=value']
$options = CLI::parseArgs($argv);
// $options = ['a' => true, 'foo-bar' => true, 'x' => 'value', 'option' => 'value']

// Check if an option exists
if (CLI::hasOption('a')) {
    // Do something
}

// Get an option value with a default
$value = CLI::getOption('option', 'default');

// Get all positional arguments (non-option arguments)
$args = CLI::getArgs();
```

**Output formatted text:**
```php
// Print without newline
CLI::print("Hello [green]World[reset]!");

// Print with newline
CLI::println("This is [bold][blue]blue and bold[reset] text.");

// Available formatting tokens:
// Colors: [black], [red], [green], [yellow], [blue], [magenta], [cyan], [white]
// Bright colors: [bright_black], [bright_red], [bright_green], etc.
// Background colors: [bg_black], [bg_red], [bg_green], etc.
// Background bright colors: [bg_bright_black], [bg_bright_red], etc.
// Styles: [bold], [dim], [italic], [underline], [blink], [reverse], [hidden]
// Reset: [reset]
```

Colours only show up on a terminal, and `NO_COLOR=1` (a real environment variable, not `.env`) turns them off.

**Get user input:**
```php
// Basic prompt
$name = CLI::prompt("Enter your name");

// Prompt with default value
$path = CLI::prompt("Enter path", "/var/www");

// Yes/no confirmation
if (CLI::confirm("Are you sure?", true)) {
    // User confirmed
}

// Selection from options
$choice = CLI::select("Choose a color", [
    'r' => 'Red',
    'g' => 'Green',
    'b' => 'Blue',
], 'g');
```

If input runs out (piped or closed STDIN) you get the default; `select()` without a default throws instead.

**Create a CLI application with commands:**
```php
<?php
// config/commands.php
use spl\CLI;

return [
    'hello' => [
        'description' => 'Say hello to someone',
        'handler'     => function (array $options, array $args): int {
            if (!$args) {
                CLI::println('[red]Hello who?[reset]');
                return 1;
            }
            CLI::println("[green]Hello, {$args[0]}![reset]");
            return 0;
        },
    ],
];
```

```php
<?php
// cli.php
require __DIR__ . '/vendor/autoload.php';

spl\SPL::run(__DIR__);
```

Run with `php cli.php hello Simon`. Running `php cli.php` (or `php cli.php help`) lists the commands - `help` is built in.

The exit code is whatever the handler returns, but only if it declares an `int` or `?int` return type (`null` means 0). Handlers without one always exit with 0, so return `1` rather than calling `exit()`. Unknown commands print an error to STDERR and exit with 1.

### Database

Set `DB_DSN` and use the `DB` facade; it connects on first use.

- `mysql://user:p%40ss@localhost/app` - percent-encode odd characters in the password
- `pgsql://user:pass@localhost:5432/app`
- `sqlite://localhost/var/app.db` - relative to the app root, and `var/` must exist (`sqlite:///abs/path.db` for absolute, `sqlite://localhost/:memory:` for in-memory)

Don't log or echo `DB_DSN`: it has the password in it. If the URL can't be parsed, the error shows it with the password masked (`mysql://user:<password>@localhost/app`), and PHP stack traces show the URL argument as redacted.

```php
$users = DB::getAll('SELECT * FROM users WHERE status = ?', ['active']);
$user  = DB::getRow('SELECT * FROM users WHERE id = :id', ['id' => 1]);
$count = DB::getOne('SELECT COUNT(*) FROM users');

DB::begin();
try {
    DB::execute('INSERT INTO users (name, email) VALUES (?, ?)', ['Bob', 'bob@example.com']);
    $id = DB::insertId();
    DB::commit();
} catch (Throwable $e) {
    DB::rollback();
    throw $e;
}
```

### Logging

**The following levels are supported:**

- `DEBUG`
- `INFO`
- `WARNING`
- `ERROR`
- `CRITICAL`

Messages below `APP_LOG_LEVEL` (default `INFO`) are ignored.

**Log a message to a file:**
```php
Log::message(message: "Hello World", level: "INFO", file: '');
```

Will output the message in this format:

```
Date Time Request-ID [LEVEL] Message
2023-07-13 17:38:10 deee16e2 [INFO] Hello World
```

`file` can be:
- `php` - send output to `error_log()`
- a filename - used as given (missing directories are created)
- an empty string - use `APP_LOG_FILE` (`SPL::init()` makes a relative path relative to the app root), with fallback to `error_log()`

**Convenience methods:**

```php
Log::debug(message: "", file: "");
Log::info(message: "", file: "");
Log::warning(message: "", file: "");
Log::error(message: "", file: "");
Log::critical(message: "", file: "");
```

### HTTP Requests

A thin cURL wrapper. Every call returns an `HttpResponse` with `status_code`, `headers` and the raw `body`; 4xx/5xx don't throw, network failures do. Requests time out after 30 seconds by default.

```php
$response = Http::get('https://api.example.com/users', ['Accept: application/json']);

if ($response->ok()) {
    $users = $response->json();
}

$response = Http::post('https://api.example.com/users', options: ['json' => ['name' => 'Simon']]);
```

Other options: `timeout`, `connect_timeout` and `follow_redirects`.

### Random Data

**Generate some random data:**
```php
Random::hex(length: 40);
Random::string(length: 10, allowed: '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ');
```

`hex()` is cryptographically secure, `string()` isn't - don't use it for passwords or tokens.

### Strings

```php
Str::slugify('Hello World! This is a test');  // 'hello-world-this-is-a-test'
Str::uncamelise('helloWorld');                // 'hello_world'
Str::pluralise('category');                   // 'categories'
Str::singularise('people');                   // 'person'
Str::ordinal(22);                             // '22nd'
Str::sizeFormat(5242880, 2);                  // '5.00 MB'
Str::seconds('1h 30m');                       // 5400
Str::parseURL('mysql://user:p%40ss@localhost/app')['pass'];  // 'p@ss'
```

There's no HTML cleaning helper - let Twig escape things, or use `htmlspecialchars()`.
