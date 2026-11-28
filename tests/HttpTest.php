<?php declare(strict_types=1);

namespace spl\tests;

use Closure;
use InvalidArgumentException;
use JsonException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;
use RuntimeException;
use spl\Http;
use spl\HttpResponse;

final class HttpTest extends TestCase {

    /** @var array<string, resource> fixture server processes keyed by name */
    private static array $servers = [];

    /** @var array<string, string> base URLs of the running fixture servers */
    private static array $urls = [];

    public static function setUpBeforeClass(): void {

        $fixtures = __DIR__ . '/fixtures/http';

        $port = self::freePort();
        self::startServer('router', [PHP_BINARY, '-S', "127.0.0.1:{$port}", "{$fixtures}/router.php"], $port);

        $port = self::freePort();
        self::startServer('continue', [PHP_BINARY, "{$fixtures}/continue-server.php", (string) $port], $port);

        // stop the servers even if the run dies before tearDownAfterClass()
        register_shutdown_function(self::stopServers(...));

    }

    public static function tearDownAfterClass(): void {
        self::stopServers();
    }

    public static function stopServers(): void {

        foreach (self::$servers as $process) {
            proc_terminate($process);
            proc_close($process);
        }

        self::$servers = [];
        self::$urls    = [];

    }

    public static function statusLineProvider(): array {
        return [
            'http/1.1' => ['HTTP/1.1 200 OK', ['http_version' => '1.1', 'status_code' => 200, 'status_message' => 'OK']],
            'multi-word reason' => ['HTTP/1.0 404 Not Found', ['http_version' => '1.0', 'status_code' => 404, 'status_message' => 'Not Found']],
            'http/2 without reason' => ['HTTP/2 200', ['http_version' => '2', 'status_code' => 200, 'status_message' => '']],
            'trailing space, empty reason' => ["HTTP/1.1 204 \r\n", ['http_version' => '1.1', 'status_code' => 204, 'status_message' => '']],
        ];
    }

    #[DataProvider('statusLineProvider')]
    public function testParseStatusLine(string $line, array $expected): void {
        self::assertSame($expected, Http::parse_status_line($line));
    }

    public function testParseStatusLineRejectsInvalidLine(): void {
        $this->expectException(RuntimeException::class);
        Http::parse_status_line('Content-Type: text/html');
    }

    public function testParseHeadersFromStringWithTrailingCrlf(): void {

        $parsed = Http::parse_headers("HTTP/1.1 200 OK\r\nContent-Type: text/html\r\nX-A: 1\r\nx-a: 2\r\nSet-Cookie: a=1\r\nSet-Cookie: b=2\r\n\r\n");

        self::assertSame(
            [
                'http'         => ['http_version' => '1.1', 'status_code' => 200, 'status_message' => 'OK'],
                'content-type' => 'text/html',
                'x-a'          => '1,2',
                'set-cookie'   => ['a=1', 'b=2'],
            ],
            $parsed,
        );

    }

    public function testParseHeadersSkipsLinesWithoutColon(): void {
        self::assertSame(['a' => 'b'], Http::parse_headers(['A: b', 'garbage']));
    }

    public function testGetReturnsTypedResponseWithRawBody(): void {

        $response = Http::get(self::url('router', '/json'));

        self::assertSame('1.1', $response->http_version);
        self::assertSame(200, $response->status_code);
        self::assertSame('OK', $response->status_message);
        self::assertSame('application/json', $response->headers['content-type']);
        self::assertSame('{"name":"spl","items":[1,2]}', $response->body);
        self::assertSame(['name' => 'spl', 'items' => [1, 2]], $response->json());
        self::assertTrue($response->ok());

    }

    public function testResponseHeadersAreNormalised(): void {

        $headers = Http::get(self::url('router', '/headers'))->headers;

        self::assertSame('hello', $headers['x-custom']);
        self::assertSame('one,two', $headers['x-multi']);
        self::assertSame(['a=1', 'b=2'], $headers['set-cookie']);
        self::assertArrayNotHasKey('http', $headers);

    }

    public function testEmptyBodyResponse(): void {

        $response = Http::get(self::url('router', '/empty'));

        self::assertSame(204, $response->status_code);
        self::assertSame('', $response->body);

    }

    public function testHeadReturnsHeadersWithoutBody(): void {

        $response = Http::head(self::url('router', '/json'));

        self::assertSame(200, $response->status_code);
        self::assertSame('application/json', $response->headers['content-type']);
        self::assertSame('', $response->body);

    }

    public function testInterimContinueResponseIsDiscarded(): void {

        // the continue server answers 400 unless the request carries Expect: 100-continue
        $body = str_repeat('x', 64 * 1024);

        $response = Http::post(self::url('continue', '/upload'), ['Content-Type: text/plain', 'Expect: 100-continue'], $body);

        self::assertSame(201, $response->status_code);
        self::assertSame('Created', $response->status_message);
        self::assertSame('yes', $response->headers['x-final']);
        self::assertSame((string) strlen($body), $response->body);

    }

    public function testPostSendsBody(): void {

        $response = Http::post(self::url('router', '/echo'), ['Content-Type: text/plain'], 'hello');

        self::assertSame(['method' => 'POST', 'content_type' => 'text/plain', 'body' => 'hello'], $response->json());

    }

    public function testDeleteUsesCustomMethod(): void {
        self::assertSame('DELETE', Http::delete(self::url('router', '/echo'))->json()['method']);
    }

    public function testOptionsUsesCustomMethod(): void {
        self::assertSame('OPTIONS', Http::options(self::url('router', '/echo'))->json()['method']);
    }

    public function testGetWithBodyKeepsGetMethod(): void {

        $response = Http::request('get', self::url('router', '/echo'), ['Content-Type: text/plain'], 'query');

        self::assertSame(['method' => 'GET', 'content_type' => 'text/plain', 'body' => 'query'], $response->json());

    }

    public function testTransportFailureThrowsWithCurlErrno(): void {

        // nothing listens on a port we just released
        $port = self::freePort();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode(CURLE_COULDNT_CONNECT);

        Http::get("http://127.0.0.1:{$port}/");

    }

    public function testDefaults(): void {
        // read at run time: PHPStan knows the constant's value and would call the comparison always true
        $defaults = (new ReflectionClassConstant(Http::class, 'DEFAULTS'))->getValue();

        self::assertSame(['connect_timeout' => 10, 'timeout' => 30, 'follow_redirects' => false], $defaults);
    }

    public static function invalidOptionsProvider(): array {
        return [
            'unknown key'              => [['timout' => 5]],
            'string timeout'           => [['timeout' => '5']],
            'float timeout'            => [['timeout' => 1.5]],
            'negative timeout'         => [['timeout' => -1]],
            'string connect timeout'   => [['connect_timeout' => '5']],
            'negative connect timeout' => [['connect_timeout' => -1]],
            'non-bool redirects'       => [['follow_redirects' => 1]],
            'null timeout'             => [['timeout' => null]],
            'null connect timeout'     => [['connect_timeout' => null]],
            'null redirects'           => [['follow_redirects' => null]],
        ];
    }

    #[DataProvider('invalidOptionsProvider')]
    public function testInvalidOptionsAreRejectedBeforeRequesting(array $options): void {

        // a request would fail with RuntimeException, so this proves validation runs first
        $this->expectException(InvalidArgumentException::class);

        Http::get('http://127.0.0.1:1/', options: $options);

    }

    public function testEmptyMethodIsRejected(): void {
        $this->expectException(InvalidArgumentException::class);
        Http::request(' ', 'http://127.0.0.1:1/');
    }

    public function testTimeoutOptionAbortsSlowRequest(): void {

        $url   = self::url('router', '/slow');
        $start = microtime(true);

        try {
            Http::get($url, options: ['timeout' => 1]);
            self::fail('Expected the request to time out');
        }
        catch (RuntimeException $e) {
            self::assertSame(CURLE_OPERATION_TIMEDOUT, $e->getCode());
            self::assertStringStartsWith('Curl error: ', $e->getMessage());
        }

        self::assertLessThan(2.0, microtime(true) - $start);

    }

    public function testDefaultsAreAppliedWithoutOptions(): void {

        // a subclass with a 1 s default timeout proves request() reads static::DEFAULTS
        $http = new class extends Http {
            public const DEFAULTS = ['connect_timeout' => 1, 'timeout' => 1, 'follow_redirects' => false];

            public function __construct() {}
        };

        $url   = self::url('router', '/slow');
        $start = microtime(true);

        try {
            $http::get($url);
            self::fail('Expected the request to time out');
        }
        catch (RuntimeException $e) {
            self::assertSame(CURLE_OPERATION_TIMEDOUT, $e->getCode());
        }

        self::assertLessThan(2.0, microtime(true) - $start);

    }

    public function testRedirectsAreNotFollowedByDefault(): void {

        $response = Http::get(self::url('router', '/redirect'));

        self::assertSame(302, $response->status_code);
        self::assertSame('/json', $response->headers['location']);
        self::assertSame('yes', $response->headers['x-redirect']);

    }

    public function testFollowedRedirectKeepsOnlyFinalHeaders(): void {

        $response = Http::get(self::url('router', '/redirect'), options: ['follow_redirects' => true]);

        self::assertSame(200, $response->status_code);
        self::assertSame('application/json', $response->headers['content-type']);
        self::assertArrayNotHasKey('location', $response->headers);
        self::assertArrayNotHasKey('x-redirect', $response->headers);
        self::assertSame(['name' => 'spl', 'items' => [1, 2]], $response->json());

    }

    public function testRedirectLoopStopsAtMaxRedirects(): void {

        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode(CURLE_TOO_MANY_REDIRECTS);

        Http::get(self::url('router', '/loop'), options: ['follow_redirects' => true]);

    }

    public function testPostFollowingSeeOtherSwitchesToGet(): void {

        $response = Http::post(self::url('router', '/see-other'), ['Content-Type: text/plain'], 'hello', ['follow_redirects' => true]);

        self::assertSame('GET', $response->json()['method']);

    }

    public static function redirectStatusProvider(): array {
        return ['301' => [301], '302' => [302], '303' => [303], '307' => [307]];
    }

    #[DataProvider('redirectStatusProvider')]
    public function testFollowedRedirectKeepsCustomMethodAndBody(int $status): void {

        $response = Http::put(self::url('router', "/r{$status}"), ['Content-Type: text/plain'], 'payload', ['follow_redirects' => true]);

        self::assertSame(['method' => 'PUT', 'content_type' => 'text/plain', 'body' => 'payload'], $response->json());

    }

    public static function postRedirectProvider(): array {
        return [
            '301' => [301, 'GET', ''],
            '302' => [302, 'GET', ''],
            '303' => [303, 'GET', ''],
            '307' => [307, 'POST', 'payload'],
        ];
    }

    #[DataProvider('postRedirectProvider')]
    public function testFollowedRedirectSwitchesPostToGetExceptOn307(int $status, string $method, string $body): void {

        $response = Http::post(self::url('router', "/r{$status}"), ['Content-Type: text/plain'], 'payload', ['follow_redirects' => true]);

        self::assertSame($method, $response->json()['method']);
        self::assertSame($body, $response->json()['body']);

    }

    public function testRedirectToNonHttpProtocolIsRejected(): void {

        $url   = self::url('router', '/to-ftp');
        $start = microtime(true);

        try {
            Http::get($url, options: ['follow_redirects' => true]);
            self::fail('Expected the ftp:// redirect to be rejected');
        }
        catch (RuntimeException $e) {
            self::assertSame(CURLE_UNSUPPORTED_PROTOCOL, $e->getCode());
        }

        self::assertLessThan(1.0, microtime(true) - $start);

    }

    public static function multipartMethodProvider(): array {
        return ['post' => [Http::post(...), 'POST'], 'put' => [Http::put(...), 'PUT']];
    }

    /**
     * @param Closure(string, list<string>, array<string, string>): HttpResponse $send
     */
    #[DataProvider('multipartMethodProvider')]
    public function testArrayBodyIsSentAsMultipart(Closure $send, string $method): void {

        $response = $send(self::url('router', '/form'), [], ['name' => 'spl', 'n' => '1']);

        self::assertSame(
            ['method' => $method, 'content_type' => 'multipart/form-data', 'fields' => ['name' => 'spl', 'n' => '1']],
            $response->json(),
        );

    }

    public function testJsonOptionEncodesBodyAndSetsContentType(): void {

        $response = Http::post(self::url('router', '/echo'), options: ['json' => ['a' => 1, 'b' => [true, null]]]);

        self::assertSame(
            ['method' => 'POST', 'content_type' => 'application/json', 'body' => '{"a":1,"b":[true,null]}'],
            $response->json(),
        );

    }

    public function testJsonOptionKeepsExplicitContentType(): void {

        $response = Http::put(self::url('router', '/echo'), ['content-type: application/vnd.x+json'], options: ['json' => ['a' => 1]]);

        self::assertSame(
            ['method' => 'PUT', 'content_type' => 'application/vnd.x+json', 'body' => '{"a":1}'],
            $response->json(),
        );

    }

    public function testJsonOptionIgnoresMalformedContentTypeHeader(): void {

        // a header with leading whitespace isn't a Content-Type header, so the json default applies
        $response = Http::post(self::url('router', '/echo'), [' Content-Type: text/x'], options: ['json' => ['a' => 1]]);

        self::assertSame('application/json', $response->json()['content_type']);

    }

    public function testJsonOptionWithBodyIsRejected(): void {
        $this->expectException(InvalidArgumentException::class);
        Http::post('http://127.0.0.1:1/', [], 'raw', ['json' => ['a' => 1]]);
    }

    public function testJsonOptionWithUnencodableValueThrows(): void {
        $this->expectException(JsonException::class);
        Http::post('http://127.0.0.1:1/', options: ['json' => NAN]);
    }

    /**
     * Returns the URL of a path on a running fixture server, or skips the test.
     */
    private static function url(string $server, string $path): string {

        if (!isset(self::$urls[$server])) {
            self::markTestSkipped("Fixture server '{$server}' is not running");
        }

        return self::$urls[$server] . $path;

    }

    private static function freePort(): int {

        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if ($socket === false) {
            return 0;
        }

        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr($name, (int) strrpos($name, ':') + 1);

    }

    /**
     * Starts a fixture server and waits up to 5 seconds for it to accept connections.
     *
     * @param list<string> $command
     */
    private static function startServer(string $name, array $command, int $port): void {

        if ($port === 0) {
            return;
        }

        $null    = ['file', '/dev/null', 'w'];
        $process = proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => $null, 2 => $null], $pipes);

        if ($process === false) {
            return;
        }

        for ($i = 0; $i < 50; $i++) {

            $conn = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);

            if ($conn !== false) {
                fclose($conn);
                self::$servers[$name] = $process;
                self::$urls[$name]    = "http://127.0.0.1:{$port}";
                return;
            }

            usleep(100_000);

        }

        proc_terminate($process);
        proc_close($process);

    }

}
