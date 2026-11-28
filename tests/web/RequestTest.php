<?php declare(strict_types=1);

namespace spl\tests\web;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use spl\web\Request;
use spl\web\WebException;

final class RequestTest extends TestCase {

    /** @var array<string, mixed> */
    private array $server = [];

    /** @var array<string, mixed> */
    private array $post = [];

    /** @var array<string, mixed> */
    private array $cookie = [];

    protected function setUp(): void {
        $this->server = $_SERVER;
        $this->post   = $_POST;
        $this->cookie = $_COOKIE;
    }

    protected function tearDown(): void {
        $_SERVER = $this->server;
        $_POST   = $this->post;
        $_COOKIE = $this->cookie;
    }

    /**
     * Replaces $_SERVER with a minimal web request environment.
     *
     * @param array<string, string> $vars
     */
    private function setServer(array $vars): void {
        $_SERVER = $vars + ['REQUEST_METHOD' => 'GET'];
        $_POST   = [];
        $_COOKIE = [];
    }

    public function testFromGlobalsWithoutQueryStringOrHost(): void {
        $this->setServer(['REQUEST_URI' => '/users']);

        $request = Request::fromGlobals();

        self::assertSame('GET', $request->getMethod());
        self::assertSame('/users', $request->getPath());
        self::assertSame('', $request->getHost());
        self::assertNull($request->lookup('page'));
    }

    public function testFromGlobalsParsesQueryString(): void {
        $this->setServer([
            'REQUEST_URI'  => '/search?a=1&b[]=2',
            'QUERY_STRING' => 'a=1&b[]=2',
            'HTTP_HOST'    => 'example.com',
        ]);

        $request = Request::fromGlobals();

        self::assertSame('/search', $request->getPath());
        self::assertSame('1', $request->lookup('a'));
        self::assertSame(['2'], $request->lookup('b'));
    }

    public function testFromGlobalsHostFallsBackToServerName(): void {
        $this->setServer(['REQUEST_URI' => '/', 'SERVER_NAME' => 'server.local']);
        self::assertSame('server.local', Request::fromGlobals()->getHost());

        $this->setServer(['REQUEST_URI' => '/', 'SERVER_NAME' => 'server.local', 'HTTP_HOST' => 'example.com']);
        self::assertSame('example.com', Request::fromGlobals()->getHost());
    }

    /**
     * @return array<string, array{0: string|null, 1: string}>
     */
    public static function pathProvider(): array {
        return [
            'plain'             => ['/users/5', '/users/5'],
            'query'             => ['/users/5?x=1', '/users/5'],
            'empty query'       => ['/a?', '/a'],
            'fragment'          => ['/a#top', '/a'],
            'colon'             => ['/p/12:30', '/p/12:30'],
            'colon and query'   => ['/a:1?x=/b:c', '/a:1'],
            'double slash'      => ['//x/y?z', '//x/y'],
            'encoded'           => ['/a%20b', '/a%20b'],
            'root'              => ['/?q=1', '/'],
            'absolute form'     => ['http://example.com/p?q', '/p'],
            'missing'           => [null, '/'],
            'empty'             => ['', '/'],
        ];
    }

    #[DataProvider('pathProvider')]
    public function testFromGlobalsPath(?string $uri, string $expected): void {
        $this->setServer($uri === null ? [] : ['REQUEST_URI' => $uri]);

        self::assertSame($expected, Request::fromGlobals()->getPath());
    }

    public function testFromGlobalsReadsHeadersPostAndCookies(): void {
        $this->setServer([
            'REQUEST_METHOD'  => 'POST',
            'REQUEST_URI'     => '/form',
            'HTTP_HOST'       => 'example.com',
            'HTTP_X_API_KEY'  => 'k',
        ]);
        $_POST   = ['name' => 'Ann'];
        $_COOKIE = ['session' => 'abc'];

        $request = Request::fromGlobals();

        self::assertSame('POST', $request->getMethod());
        self::assertSame('k', $request->getHeader('x-api-key'));
        self::assertSame(['name' => 'Ann'], $request->getBody());
        self::assertSame('abc', $request->getCookie('session'));
    }

    public function testFromGlobalsReadsUnprefixedContentHeaders(): void {
        // Apache and other CGI-style SAPIs expose these without the HTTP_ prefix
        $this->setServer([
            'REQUEST_METHOD' => 'POST',
            'REQUEST_URI'    => '/api',
            'CONTENT_TYPE'   => 'application/json; charset=utf-8',
            'CONTENT_LENGTH' => '7',
        ]);

        $request = Request::fromGlobals();

        self::assertSame('application/json; charset=utf-8', $request->getHeader('content-type'));
        self::assertSame('7', $request->getHeader('content-length'));
    }

    public function testFromGlobalsPrefersHttpContentHeaders(): void {
        $this->setServer([
            'REQUEST_URI'         => '/api',
            'CONTENT_TYPE'        => 'text/plain',
            'HTTP_CONTENT_TYPE'   => 'application/json',
            'CONTENT_LENGTH'      => '1',
            'HTTP_CONTENT_LENGTH' => '2',
        ]);

        $request = Request::fromGlobals();

        self::assertSame('application/json', $request->getHeader('content-type'));
        self::assertSame('2', $request->getHeader('content-length'));
    }

    private function makeRequest(): Request {
        return new Request(
            'POST',
            'example.com',
            '/users',
            ['page' => '2', 'name' => 'from-query'],
            ['name' => 'from-body', 'email' => 'user@example.com'],
            ['Content-Type' => 'application/x-www-form-urlencoded', 'X-Custom-Header' => 'abc'],
            ['session' => 'xyz'],
            '203.0.113.5',
        );
    }

    public function testGetters(): void {
        $request = $this->makeRequest();

        self::assertSame('POST', $request->getMethod());
        self::assertSame('example.com', $request->getHost());
        self::assertSame('/users', $request->getPath());
        self::assertSame('203.0.113.5', $request->getSourceIP());
        self::assertSame(['name' => 'from-body', 'email' => 'user@example.com'], $request->getBody());
    }

    public function testHeadersAreCaseInsensitive(): void {
        $request = $this->makeRequest();

        self::assertSame('abc', $request->getHeader('x-custom-header'));
        self::assertSame('abc', $request->getHeader('X-CUSTOM-HEADER'));
        self::assertSame('application/x-www-form-urlencoded', $request->getHeader('content-type'));
        self::assertSame('', $request->getHeader('authorization'));
    }

    public function testCookies(): void {
        $request = $this->makeRequest();

        self::assertSame('xyz', $request->getCookie('session'));
        self::assertSame('', $request->getCookie('missing'));
    }

    public function testLookupChecksQueryThenBodyThenDefault(): void {
        $request = $this->makeRequest();

        self::assertSame('2', $request->lookup('page'));
        self::assertSame('from-query', $request->lookup('name'));
        self::assertSame('user@example.com', $request->lookup('email'));
        self::assertSame('default', $request->lookup('missing', 'default'));
    }

    public function testJsonBodyIsDecoded(): void {
        $request = new Request(
            'POST',
            'example.com',
            '/api/users',
            body: '{"name":"John","tags":["a","b"]}',
            headers: ['Content-Type' => 'application/json'],
        );

        self::assertSame(['name' => 'John', 'tags' => ['a', 'b']], $request->getBody());
        self::assertSame('John', $request->lookup('name'));
    }

    /**
     * @param array<string, string> $query
     */
    private function makeJsonRequest(string $body, string $content_type = 'application/json', array $query = []): Request {
        return new Request('POST', 'example.com', '/api', query: $query, body: $body, headers: ['Content-Type' => $content_type]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function jsonContentTypeProvider(): array {
        return [
            'charset parameter' => ['application/json; charset=utf-8'],
            'mixed case'        => ['Application/JSON'],
            'whitespace'        => [' application/json ;charset=UTF-8'],
        ];
    }

    #[DataProvider('jsonContentTypeProvider')]
    public function testJsonBodyIsDetectedByMediaType(string $content_type): void {
        $request = $this->makeJsonRequest('{"a":1}', $content_type);

        self::assertSame(['a' => 1], $request->getBody());
    }

    public function testNonJsonBodyIsLeftAsString(): void {
        $request = $this->makeJsonRequest('{"a":1}', 'text/plain');

        self::assertSame('{"a":1}', $request->getBody());
    }

    public function testArrayBodyIsNotDecoded(): void {
        $request = new Request('POST', 'example.com', '/api', body: ['a' => '1'], headers: ['Content-Type' => 'application/json']);

        self::assertSame(['a' => '1'], $request->getBody());
    }

    /**
     * @return array<string, array{0: string, 1: mixed}>
     */
    public static function jsonValueProvider(): array {
        return [
            'empty object' => ['{}', []],
            'empty array'  => ['[]', []],
            'zero'         => ['0', 0],
            'false'        => ['false', false],
            'string'       => ['"abc"', 'abc'],
            'null'         => ['null', null],
        ];
    }

    #[DataProvider('jsonValueProvider')]
    public function testValidJsonBodyIsDecodedOnce(string $body, mixed $expected): void {
        $request = $this->makeJsonRequest($body);

        self::assertSame($expected, $request->getBody());
        self::assertSame($expected, $request->getBody());
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function emptyJsonBodyProvider(): array {
        return [
            'GET empty'         => ['GET', ''],
            'GET whitespace'    => ['GET', " \r\n\t"],
            'DELETE empty'      => ['DELETE', ''],
            'POST empty'        => ['POST', ''],
            'PUT whitespace'    => ['PUT', '  '],
        ];
    }

    #[DataProvider('emptyJsonBodyProvider')]
    public function testEmptyJsonBodyIsNoBody(string $method, string $body): void {
        // API clients often send a JSON content-type on every request, including bodiless ones
        $request = new Request($method, 'example.com', '/list', query: ['page' => '2'], body: $body, headers: ['Content-Type' => 'application/json']);

        self::assertSame(10, $request->lookup('limit', 10));
        self::assertSame('2', $request->lookup('page'));
        self::assertSame($body, $request->getBody());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function badJsonProvider(): array {
        return [
            'invalid'          => ['{bad'],
            'truncated'        => ['{"a":'],
            'leading space'    => [' {bad'],
            'control char'     => ["\0"],
        ];
    }

    #[DataProvider('badJsonProvider')]
    public function testBadJsonBodyThrowsBadRequestFromGetBody(string $body): void {
        // constructing must not throw: SPL::run() builds the request outside App::handle()
        $request = $this->makeJsonRequest($body);

        try {
            $request->getBody();
            self::fail('Expected WebException');
        }
        catch (WebException $e) {
            self::assertSame(400, $e->getCode());
            self::assertStringStartsWith('Invalid JSON request body', $e->getMessage());
        }

        // and keeps failing on later calls
        $this->expectException(WebException::class);
        $this->expectExceptionCode(400);
        $request->lookup('name');
    }

    public function testLookupOfQueryKeyDoesNotReadBadJsonBody(): void {
        $request = $this->makeJsonRequest('{bad', query: ['page' => '2']);

        self::assertSame('2', $request->lookup('page'));
    }

    public function testLookupOnScalarJsonBodyReturnsDefault(): void {
        $request = $this->makeJsonRequest('"abc"');

        self::assertSame('none', $request->lookup('name', 'none'));
    }

    public function testAttributes(): void {
        $request = $this->makeRequest();

        self::assertNull($request->getAttribute('user'));
        self::assertSame('guest', $request->getAttribute('user', 'guest'));

        $request->setAttribute('user', 'alice');

        self::assertSame('alice', $request->getAttribute('user'));
    }

}
