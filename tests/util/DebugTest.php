<?php declare(strict_types=1);

namespace spl\tests\util;

use ErrorException;
use PHPUnit\Framework\TestCase;
use spl\util\Debug;

final class DebugTest extends TestCase {

    public function testFormatsScalars(): void {
        $debug = new Debug();

        self::assertSame('null', $debug->toString(null));
        self::assertSame('bool(true)', $debug->toString(true));
        self::assertSame('int(42)', $debug->toString(42));
        self::assertSame('float(1.5)', $debug->toString(1.5));
        self::assertStringEndsWith('"abc"', $debug->toString('abc'));
    }

    public function testAsciiStringHasNoEncodingLabel(): void {
        self::assertSame('string(3) "abc"', (new Debug())->toString('abc'));
    }

    public function testNonAsciiStringShowsEncoding(): void {
        $debug = new Debug();

        self::assertSame("string(5; UTF-8) \"caf\xc3\xa9\"", $debug->toString("caf\xc3\xa9"));
        self::assertStringStartsWith('string(4; Windows-1252) ', $debug->toString("caf\xe9"));
    }

    public function testFormatsErrorExceptionWithSeverity(): void {
        $output = (new Debug())->toString(new ErrorException('Something broke', 0, E_WARNING));

        self::assertStringStartsWith('ErrorException {', $output);
        self::assertMatchesRegularExpression('/Severity\s*: string\(7[^)]*\) "WARNING"/', $output);
        self::assertStringContainsString('"Something broke"', $output);
    }

    public function testFormatsNonPublicObjectProperties(): void {
        $object = new class {
            private string $secret = 'hidden';
            protected int $count = 3;

            // reads $secret, so PHPStan doesn't report it as written but never read
            public function secret(): string {
                return $this->secret;
            }
        };

        $output = (new Debug())->toString($object);

        self::assertMatchesRegularExpression('/secret: string\(6[^)]*\) "hidden"/', $output);
        self::assertStringContainsString('count: int(3)', $output);
    }

    public function testFormatsStreamResourceWithMetadata(): void {
        $stream = fopen('php://memory', 'r');
        self::assertIsResource($stream);

        try {
            $output = (new Debug())->toString($stream);

            self::assertStringStartsWith(sprintf('resource(#%d; stream) {', (int) $stream), $output);
            self::assertMatchesRegularExpression('/Wrapper Type\s*: string\(3\) "PHP"/', $output);
        }
        finally {
            fclose($stream);
        }
    }

}
