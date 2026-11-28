<?php declare(strict_types=1);

namespace spl\tests\web;

use Exception;
use InvalidArgumentException;
use JsonException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RuntimeException;
use spl\web\Response;
use spl\web\WebException;

final class ResponseTest extends TestCase {

    public function testHtml(): void {
        $response = Response::html('<h1>Hello</h1>');

        self::assertSame(['code' => 200, 'message' => 'OK'], $response->getStatus());
        self::assertSame('text/html; charset=UTF-8', $response->getHeader('content-type'));
        self::assertSame('<h1>Hello</h1>', $response->getBody());
    }

    public function testHtmlWithStatus(): void {
        $response = Response::html('<h1>Missing</h1>', 404);

        self::assertSame(['code' => 404, 'message' => 'Not Found'], $response->getStatus());
    }

    public function testJson(): void {
        $response = Response::json(['status' => 'ok', 'count' => 2], 201);

        self::assertSame(['code' => 201, 'message' => 'Created'], $response->getStatus());
        self::assertSame('application/json; charset=UTF-8', $response->getHeader('content-type'));
        self::assertSame('{"status":"ok","count":2}', $response->getBody());
    }

    public function testText(): void {
        $response = Response::text('plain words');

        self::assertSame(200, $response->getStatus()['code']);
        self::assertSame('text/plain; charset=UTF-8', $response->getHeader('Content-Type'));
        self::assertSame('plain words', $response->getBody());
    }

    public function testRedirect(): void {
        $response = Response::redirect('/login');

        self::assertSame(302, $response->getStatus()['code']);
        self::assertSame('/login', $response->getHeader('location'));
        self::assertTrue($response->isRedirect());
    }

    public function testPermanentRedirect(): void {
        $response = Response::redirect('/new-home', true);

        self::assertSame(301, $response->getStatus()['code']);
        self::assertSame('/new-home', $response->getHeader('location'));
    }

    public function testSetHeaderNormalisesNameAndRemovesOnNull(): void {
        $response = Response::text('x')->setHeader('X-Custom', 'value');

        self::assertSame('value', $response->getHeader('x-custom'));

        $response->setHeader('X-Custom', null);

        self::assertNull($response->getHeader('x-custom'));
    }

    /**
     * @return array<int, array{0: int, 1: string}>
     */
    public static function addedStatusProvider(): array {
        return [
            '308' => [308, 'Permanent Redirect'],
            '422' => [422, 'Unprocessable Content'],
            '429' => [429, 'Too Many Requests'],
        ];
    }

    #[DataProvider('addedStatusProvider')]
    public function testAddedStatusCodes(int $code, string $message): void {
        $response = Response::html('', $code);

        self::assertSame(['code' => $code, 'message' => $message], $response->getStatus());
    }

    public function testPermanentRedirectStatusIsRedirect(): void {
        self::assertTrue(Response::html('', 308)->isRedirect());
    }

    public function testUnknownStatusCodeIsRejected(): void {
        $this->expectException(Exception::class);
        $this->expectExceptionMessageIs('299 is not a valid HTTP status code');

        Response::html('', 299);
    }

    public function testJsonThrowsOnMalformedUtf8(): void {
        $this->expectException(JsonException::class);
        $this->expectExceptionMessageIsOrContains('Malformed UTF-8');

        Response::json(['x' => "\xB1\x31"]);
    }

    public function testFromThrowableEscapesMessage(): void {
        $response = Response::fromThrowable(WebException::badRequest('<script>alert("x\'1")</script>'));

        self::assertSame(400, $response->getStatus()['code']);
        self::assertSame('<h1>&lt;script&gt;alert(&quot;x&#039;1&quot;)&lt;/script&gt;</h1>', $response->getBody());
    }

    public function testFromThrowableUsesServerErrorForOtherExceptions(): void {
        $response = Response::fromThrowable(new RuntimeException('boom'));

        self::assertSame(500, $response->getStatus()['code']);
        self::assertTrue($response->isServerError());
    }

    public function testFromThrowableUsesServerErrorForUnknownWebExceptionStatus(): void {
        $response = Response::fromThrowable(new WebException('<b>teapot</b>', 418));

        self::assertSame(['code' => 500, 'message' => 'Internal Server Error'], $response->getStatus());
        self::assertSame('<h1>&lt;b&gt;teapot&lt;/b&gt;</h1>', $response->getBody());
    }

    public function testContentLengthIsAString(): void {
        self::assertSame('3', Response::text('abc')->getHeader('content-length'));
        self::assertSame('2', Response::text('é')->getHeader('content-length'));
    }

    public function testCookieDefaultsToHttpOnlyAndSameSiteLax(): void {
        $response = Response::text('x')->setCookie('session', 'abc');

        self::assertSame([
            'value'    => 'abc',
            'expires'  => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => false,
            'httponly' => true,
            'samesite' => 'Lax',
        ], $response->getCookie('session'));
    }

    public function testCookiePositionalArgumentsStillWork(): void {
        $before = time();
        $cookie = Response::text('x')->setCookie('s', 'v', 60, '/app', 'example.com')->getCookie('s');

        self::assertIsArray($cookie);
        self::assertGreaterThanOrEqual($before + 60, $cookie['expires']);
        self::assertLessThanOrEqual(time() + 60, $cookie['expires']);
        self::assertSame('/app', $cookie['path']);
        self::assertSame('example.com', $cookie['domain']);
        self::assertTrue($cookie['httponly']);
    }

    public function testCookieOptionsCanBeSet(): void {
        $cookie = Response::text('x')
            ->setCookie('s', 'v', secure: true, httponly: false, samesite: 'strict')
            ->getCookie('s');

        self::assertIsArray($cookie);
        self::assertTrue($cookie['secure']);
        self::assertFalse($cookie['httponly']);
        self::assertSame('Strict', $cookie['samesite']);

        $cookie = Response::text('x')->setCookie('s', 'v', secure: true, samesite: 'NONE')->getCookie('s');

        self::assertIsArray($cookie);
        self::assertSame('None', $cookie['samesite']);
    }

    public function testCookieRejectsUnknownSameSite(): void {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('Invalid SameSite value: bogus');

        Response::text('x')->setCookie('s', 'v', samesite: 'bogus');
    }

    public function testCookieIsRemovedOnNull(): void {
        $response = Response::text('x')->setCookie('s', 'v')->setCookie('s', null);

        self::assertNull($response->getCookie('s'));
        self::assertSame([], $response->getCookies());
    }

    public function testCookieOptionsPassedToSetcookie(): void {
        // send() can't be observed in CLI (headers_list() is always empty), so test the options it passes
        $response = Response::text('x')->setCookie('s', 'v', 60, '/app', 'example.com', true, false, 'strict');

        $cookie = $response->getCookie('s');
        self::assertIsArray($cookie);

        $options = (new ReflectionMethod(Response::class, 'cookieOptions'))->invoke(null, $cookie);

        self::assertSame([
            'expires'  => $cookie['expires'],
            'path'     => '/app',
            'domain'   => 'example.com',
            'secure'   => true,
            'httponly' => false,
            'samesite' => 'Strict',
        ], $options);

        $defaults = Response::text('x')->setCookie('s', 'v')->getCookie('s');
        self::assertIsArray($defaults);

        self::assertSame([
            'expires'  => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => false,
            'httponly' => true,
            'samesite' => 'Lax',
        ], (new ReflectionMethod(Response::class, 'cookieOptions'))->invoke(null, $defaults));
    }

}
