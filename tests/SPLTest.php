<?php declare(strict_types=1);

namespace spl\tests;

use PHPUnit\Framework\Attributes\DataProvider;
use ErrorException;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;
use spl\SPL;

/**
 * End-to-end tests for SPL::init() and its error handling.
 *
 * SPL::init() defines process-wide constants and SPL::error() exits, so most tests run a fixture
 * script in its own PHP process, inside a temporary application root, and inspect the exit code,
 * output and log files. The handleError() tests call the handler directly and need no init().
 */
final class SPLTest extends TestCase {

    private const string MESSAGE = 'spl-test-boom';

    /**
     * Prints the request ID, then reports an exception through SPL::error().
     */
    private const string CAUGHT_ERROR = <<<'PHP'
        SPL::init(__DIR__);
        echo SPL_REQUEST_ID;
        try {
            throw new RuntimeException('spl-test-boom');
        }
        catch (Throwable $e) {
            SPL::error($e);
        }
        PHP;

    private string $root;

    private string $cwd;

    protected function setUp(): void {
        $this->root = $this->makeTempDir('spl-root-');
        $this->cwd  = $this->makeTempDir('spl-cwd-');
    }

    protected function tearDown(): void {
        $this->removeDir($this->root);
        $this->removeDir($this->cwd);
    }

    public function testRelativeLogFileResolvesAgainstRootAndCreatesDirectory(): void {
        $result = $this->runFixture(
            'SPL::init(__DIR__); echo SPL_REQUEST_ID; Log::info("hello");',
            ['APP_LOG_FILE' => 'logs/app.log'],
        );

        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertFileExists("{$this->root}/logs/app.log");
        self::assertStringContainsString("{$result['stdout']} [INFO] hello", $this->readLog('logs/app.log'));
        self::assertSame([], $this->listDir($this->cwd));
    }

    public function testAbsoluteLogFileIsUsedAsIs(): void {
        $file = "{$this->cwd}/abs/app.log";

        $result = $this->runFixture('SPL::init(__DIR__); Log::info("hello");', ['APP_LOG_FILE' => $file]);

        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertStringContainsString('[INFO] hello', (string) file_get_contents($file));
    }

    /**
     * Windows absolute paths are kept as they are. On Linux they are plain relative names, so the
     * file lands in the fixture's working directory rather than under the root.
     */
    #[DataProvider('windowsPathProvider')]
    public function testWindowsAbsoluteLogFileIsNotResolvedAgainstRoot(string $file): void {
        $result = $this->runFixture('SPL::init(__DIR__); Log::info("hello");', ['APP_LOG_FILE' => $file]);

        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertSame(['.env', 'run.php'], $this->listDir($this->root));
        self::assertNotSame([], $this->listDir($this->cwd));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function windowsPathProvider(): array {
        return [
            'drive, backslash'     => ['C:\\logs\\app.log'],
            'drive, forward slash' => ['c:/logs/app.log'],
            'UNC'                  => ['\\\\server\\share\\app.log'],
        ];
    }

    public function testPhpLogFileUsesErrorLog(): void {
        $result = $this->runFixture('SPL::init(__DIR__); Log::info("hello");', ['APP_LOG_FILE' => 'php']);

        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertStringContainsString('[INFO] hello', $result['stderr']);
        self::assertFileDoesNotExist("{$this->root}/php");
    }

    public function testCliErrorWritesTraceToStderrWhenLoggingToFile(): void {
        $result = $this->runFixture(self::CAUGHT_ERROR, ['APP_LOG_FILE' => 'logs/app.log']);

        self::assertSame(1, $result['exit'], $result['stderr']);
        self::assertStringContainsString('RuntimeException {', $result['stderr']);
        self::assertSame(1, substr_count($result['stderr'], self::MESSAGE));

        $log = $this->readLog('logs/app.log');
        self::assertStringContainsString("{$result['stdout']} [ERROR] RuntimeException {", $log);
        self::assertSame(1, substr_count($log, self::MESSAGE));
    }

    /**
     * @param array<string, string> $env
     */
    #[DataProvider('terminalLogProvider')]
    public function testCliErrorIsPrintedOnceWhenLogIsTheTerminal(array $env): void {
        $result = $this->runFixture(self::CAUGHT_ERROR, $env);

        self::assertSame(1, $result['exit'], $result['stderr']);
        self::assertSame(1, substr_count($result['stderr'], self::MESSAGE), $result['stderr']);
    }

    /**
     * @return array<string, array{array<string, string>}>
     */
    public static function terminalLogProvider(): array {
        return [
            'no log file'                 => [[]],
            'php log file'                => [['APP_LOG_FILE' => 'php']],
            'error level not logged'      => [['APP_LOG_LEVEL' => 'critical']],
            'php log file, level ignored' => [['APP_LOG_FILE' => 'php', 'APP_LOG_LEVEL' => 'critical']],
        ];
    }

    public function testCliErrorIsPrintedWhenErrorLogIsAFile(): void {
        $result = $this->runFixture(self::CAUGHT_ERROR, [], ["error_log={$this->root}/php.log"]);

        self::assertSame(1, $result['exit'], $result['stderr']);
        self::assertSame(1, substr_count($result['stderr'], self::MESSAGE), $result['stderr']);
        self::assertStringContainsString(self::MESSAGE, $this->readLog('php.log'));
    }

    public function testUncaughtExceptionAfterInitIsHandled(): void {
        $result = $this->runFixture(
            "SPL::init(__DIR__);\necho SPL_REQUEST_ID;\nthrow new RuntimeException('spl-test-boom');",
            ['APP_LOG_FILE' => 'logs/app.log'],
        );

        self::assertSame(1, $result['exit'], $result['stderr']);
        self::assertSame(1, substr_count($result['stderr'], self::MESSAGE), $result['stderr']);
        self::assertStringNotContainsString('PHP Fatal error', $result['stderr']);

        $log = $this->readLog('logs/app.log');
        self::assertStringContainsString("{$result['stdout']} [ERROR] RuntimeException {", $log);
        self::assertSame(1, substr_count($log, self::MESSAGE));
    }

    public function testDebugConvertsWarningsToExceptions(): void {
        $result = $this->runFixture('SPL::init(__DIR__); echo $undefined; echo "after";', ['APP_DEBUG' => 'true']);

        self::assertSame(1, $result['exit'], $result['stderr']);
        self::assertStringContainsString('ErrorException {', $result['stderr']);
        self::assertStringContainsString('WARNING', $result['stderr']);
        self::assertStringContainsString('Undefined variable $undefined', $result['stderr']);
        self::assertStringNotContainsString('after', $result['stdout']);
    }

    public function testDebugLeavesSuppressedWarningsAlone(): void {
        $result = $this->runFixture('SPL::init(__DIR__); echo @$undefined; echo "after";', ['APP_DEBUG' => 'true']);

        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertSame('after', $result['stdout']);
        self::assertSame('', $result['stderr']);
    }

    public function testNonDebugLeavesWarningsToPhp(): void {
        $result = $this->runFixture('SPL::init(__DIR__); echo $undefined; echo "after";', ['APP_DEBUG' => 'false']);

        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertSame('after', $result['stdout']);
        self::assertStringContainsString('PHP Warning:  Undefined variable $undefined', $result['stderr']);
        self::assertStringNotContainsString('ErrorException', $result['stderr']);
    }

    /**
     * @param array<string, string> $env
     */
    #[DataProvider('fatalErrorProvider')]
    public function testFatalErrorIsHandledAtShutdown(string $code, string $message, array $env): void {
        $result = $this->runFixture("SPL::init(__DIR__);\necho SPL_REQUEST_ID;\n{$code}", $env + ['APP_LOG_FILE' => 'logs/app.log']);

        // PHP's own status for a fatal error
        self::assertSame(255, $result['exit'], $result['stderr']);

        self::assertStringContainsString('ErrorException {', $result['stderr']);
        self::assertStringContainsString('"ERROR"', $result['stderr']);
        self::assertStringContainsString($message, $result['stderr']);

        $log = $this->readLog('logs/app.log');
        self::assertStringContainsString("{$result['stdout']} [ERROR] ErrorException {", $log);
        self::assertSame(1, substr_count($log, $message), $log);
    }

    /**
     * @return array<string, array{string, string, array<string, string>}>
     */
    public static function fatalErrorProvider(): array {
        // a linked list of small objects, so memory runs out on a small allocation
        $out_of_memory = 'ini_set("memory_limit", "16M"); $a = null; while (true) { $o = new stdClass(); $o->next = $a; $a = $o; }';
        $time_limit    = 'set_time_limit(1); while (true) {}';

        return [
            'out of memory'          => [$out_of_memory, 'Allowed memory size', []],
            'out of memory in debug' => [$out_of_memory, 'Allowed memory size', ['APP_DEBUG' => 'true']],
            'time limit'             => [$time_limit, 'Maximum execution time', []],
        ];
    }

    public function testDebugWebRequestWithoutQueryStringIsNotAnError(): void {
        // php -S leaves QUERY_STRING unset when the URL has no query string
        $code = <<<'PHP'
            SPL::init(__DIR__);
            $_SERVER = ['REQUEST_METHOD' => 'GET', 'HTTP_HOST' => 'localhost', 'REQUEST_URI' => '/path'];
            echo \spl\web\Request::fromGlobals()->getPath();
            PHP;

        $result = $this->runFixture($code, ['APP_DEBUG' => 'true']);

        self::assertSame(0, $result['exit'], $result['stderr']);
        self::assertSame('/path', $result['stdout']);
    }

    public function testWebExceptionWithUnknownStatusIsReportedAsServerError(): void {
        mkdir("{$this->root}/config");
        file_put_contents(
            "{$this->root}/config/routes.php",
            "<?php\nreturn ['GET:/teapot' => fn() => throw new spl\\web\\WebException('spl-test-teapot', 418)];\n",
        );

        // fully qualified: the fixture's `use spl\SPL` would turn spl\web\App into spl\SPL\web\App
        $result = $this->runFixture("SPL::init(__DIR__);\n\\spl\\web\\App::handle(new \\spl\\web\\Request('GET', 'localhost', '/teapot'));");

        self::assertSame(1, $result['exit'], $result['stderr']);
        self::assertStringContainsString('spl\\web\\WebException {', $result['stderr']);
        self::assertStringContainsString('spl-test-teapot', $result['stderr']);
        self::assertStringNotContainsString('is not a valid HTTP status code', $result['stderr']);
    }

    /**
     * Debug mode turns every deprecation into an exception, so Twig must not raise any. Runs in a
     * child process because PHPUnit masks error_reporting() inside tests, which hides them from
     * SPL's handler. Guards the twig/twig minimum in composer.json (3.8 and older fail on PHP 8.4).
     */
    public function testDebugRenderRaisesNoDeprecations(): void {
        mkdir("{$this->root}/templates");
        file_put_contents(
            "{$this->root}/templates/list.twig",
            "{% set count = names|length %}{% if count %}{% for name in names %}{{ loop.index }}:{{ name|upper }} {% endfor %}{% endif %}{{ title|default('none')|e }}/{{ count }}",
        );

        $result = $this->runFixture(
            "SPL::init(__DIR__);\necho SPL::render('list.twig', ['names' => ['a', 'b'], 'title' => null]);",
            ['APP_DEBUG' => 'true'],
            ['error_reporting=-1'],
        );

        self::assertSame(['exit' => 0, 'stdout' => '1:A 2:B none/2', 'stderr' => ''], $result);
    }

    public function testHandleErrorThrowsErrorException(): void {
        $level = error_reporting(E_ALL);

        try {
            SPL::handleError(E_WARNING, 'msg', 'f.php', 7);
            self::fail('No exception thrown');
        }
        catch (ErrorException $e) {
            self::assertSame('msg', $e->getMessage());
            self::assertSame(E_WARNING, $e->getSeverity());
            self::assertSame('f.php', $e->getFile());
            self::assertSame(7, $e->getLine());
        }
        finally {
            error_reporting($level);
        }
    }

    public function testHandleErrorIgnoresUnreportedErrors(): void {
        $level = error_reporting(E_ALL & ~E_WARNING);

        try {
            self::assertFalse(SPL::handleError(E_WARNING, 'msg', 'f.php', 7));
        }
        finally {
            error_reporting($level);
        }
    }

    /**
     * @param array<string, string> $env
     */
    #[DataProvider('debugProvider')]
    public function testLogWriteFailureStillReportsTheError(array $env, string $failure): void {
        // a directory where the log file should be, so the log can't be written
        mkdir("{$this->root}/app.log");

        $result = $this->runFixture(self::CAUGHT_ERROR, $env + ['APP_LOG_FILE' => 'app.log']);

        self::assertSame(1, $result['exit'], $result['stderr']);
        self::assertSame(1, substr_count($result['stderr'], self::MESSAGE), $result['stderr']);
        // PHP 8.6.0-dev leaves the path out of the warning: file_put_contents(): Failed to open stream
        $path = preg_quote("{$this->root}/app.log", '/');
        self::assertMatchesRegularExpression(
            '/' . preg_quote($failure, '/') . " file_put_contents\\(({$path})?\\): Failed to open stream: Is a directory/",
            $result['stderr'],
        );
        self::assertStringNotContainsString('PHP Fatal error', $result['stderr']);
    }

    /**
     * @param array<string, string> $env
     */
    #[DataProvider('debugProvider')]
    public function testUncreatableLogDirectoryReportsTheRealCause(array $env, string $failure): void {
        if (posix_geteuid() === 0) {
            self::markTestSkipped('root can write to a read-only directory');
        }

        mkdir("{$this->root}/ro", 0555);

        try {
            $result = $this->runFixture(self::CAUGHT_ERROR, $env + ['APP_LOG_FILE' => 'ro/sub/app.log']);
        }
        finally {
            chmod("{$this->root}/ro", 0755);
        }

        self::assertSame(1, $result['exit'], $result['stderr']);
        self::assertSame(1, substr_count($result['stderr'], self::MESSAGE), $result['stderr']);
        self::assertStringContainsString("{$failure} Unable to create log directory {$this->root}/ro/sub: mkdir(): Permission denied", $result['stderr']);
        self::assertStringNotContainsString('No such file or directory', $result['stderr']);
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function debugProvider(): array {
        return [
            // the warning becomes an exception, so SPL::error() falls back to error_log()
            'debug'    => [['APP_DEBUG' => 'true'], 'Unable to write log:'],
            // PHP reports the warning itself
            'no debug' => [['APP_DEBUG' => 'false'], 'PHP Warning: '],
        ];
    }

    public function testFixtureOutputLargerThanAPipeBufferIsRead(): void {
        // stderr fills its pipe before anything is written to stdout
        $result = $this->runFixture('fwrite(STDERR, str_repeat("e", 200000)); echo str_repeat("o", 200000);');

        self::assertSame(0, $result['exit']);
        self::assertSame(200000, strlen($result['stdout']));
        self::assertSame(200000, strlen($result['stderr']));
    }

    public function testFixtureThatNeverFinishesFailsTheTest(): void {
        try {
            $this->runFixture('echo "started"; while (true) { usleep(100000); }', timeout: 1);
        }
        catch (AssertionFailedError $e) {
            self::assertStringContainsString('Fixture did not finish within 1 s', $e->getMessage());
            self::assertStringContainsString('started', $e->getMessage());
            return;
        }

        self::fail('The fixture was not stopped');
    }

    /**
     * Runs a fixture script in a separate PHP process.
     *
     * The script lives in the temporary application root, with the given variables in its .env
     * file, and runs with a different working directory so relative paths can be checked.
     *
     * @param array<string, string> $env
     * @param list<string> $ini
     * @param int $timeout Seconds before the fixture is killed and the test fails
     * @return array{exit: int, stdout: string, stderr: string}
     */
    private function runFixture(string $code, array $env = [], array $ini = [], int $timeout = 30): array {
        $lines = [];
        foreach ($env as $k => $v) {
            $lines[] = "{$k}={$v}";
        }
        file_put_contents("{$this->root}/.env", implode("\n", $lines) . "\n");

        $autoload = var_export(dirname(__DIR__) . '/vendor/autoload.php', true);
        file_put_contents("{$this->root}/run.php", "<?php declare(strict_types=1);\nrequire {$autoload};\nuse spl\\SPL;\nuse spl\\Log;\n{$code}\n");

        // a known baseline: PHP's own error display off, its error log on and sent to stderr
        $command = [PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log='];
        foreach ($ini as $setting) {
            $command[] = '-d';
            $command[] = $setting;
        }
        $command[] = "{$this->root}/run.php";

        // don't let the test runner's own APP_* variables leak into the fixture
        $process_env = array_filter(
            getenv(),
            fn(string $k): bool => !str_starts_with($k, 'APP_') && !str_starts_with($k, 'DB_'),
            ARRAY_FILTER_USE_KEY,
        );

        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $this->cwd, $process_env);
        self::assertIsResource($process);

        // read both pipes as data arrives, so a fixture blocked on a full stderr pipe can't deadlock
        // us while we wait for stdout, and give up at the deadline so a stuck fixture can't hang
        $open   = [1 => $pipes[1], 2 => $pipes[2]];
        $output = [1 => '', 2 => ''];
        foreach ($open as $pipe) {
            stream_set_blocking($pipe, false);
        }

        $deadline = microtime(true) + $timeout;

        while ($open !== []) {

            $remaining = $deadline - microtime(true);

            if ($remaining <= 0) {
                proc_terminate($process, 9);
                foreach ($open as $pipe) {
                    fclose($pipe);
                }
                proc_close($process);
                self::fail("Fixture did not finish within {$timeout} s\nstdout: {$output[1]}\nstderr: {$output[2]}");
            }

            $read   = array_values($open);
            $write  = null;
            $except = null;

            if (stream_select($read, $write, $except, (int) $remaining, (int) (fmod($remaining, 1) * 1_000_000)) === false) {
                self::fail('stream_select() failed while reading the fixture output');
            }

            foreach ($open as $fd => $pipe) {
                if (!in_array($pipe, $read, true)) {
                    continue;
                }
                $output[$fd] .= (string) fread($pipe, 65536);
                if (feof($pipe)) {
                    fclose($pipe);
                    unset($open[$fd]);
                }
            }

        }

        return ['exit' => proc_close($process), 'stdout' => $output[1], 'stderr' => $output[2]];
    }

    private function readLog(string $path): string {
        $content = file_get_contents("{$this->root}/{$path}");
        self::assertIsString($content);
        return $content;
    }

    /**
     * @return list<string>
     */
    private function listDir(string $dir): array {
        return array_values(array_diff(scandir($dir) ?: [], ['.', '..']));
    }

    private function makeTempDir(string $prefix): string {
        $dir = tempnam(sys_get_temp_dir(), $prefix);
        self::assertIsString($dir);
        unlink($dir);
        mkdir($dir);
        return $dir;
    }

    private function removeDir(string $dir): void {
        if (!is_dir($dir)) {
            return;
        }
        foreach ($this->listDir($dir) as $item) {
            $path = "{$dir}/{$item}";
            is_dir($path) && !is_link($path) ? $this->removeDir($path) : unlink($path);
        }
        rmdir($dir);
    }

}
