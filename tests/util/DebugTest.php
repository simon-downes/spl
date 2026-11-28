<?php declare(strict_types=1);

namespace spl\tests\util;

use ErrorException;
use PHPUnit\Framework\TestCase;
use spl\util\Debug;

final class DebugTest extends TestCase {

    public function testFormatsScalars(): void {
        $debug = new Debug();

        $this->assertSame('null', $debug->toString(null));
        $this->assertSame('bool(true)', $debug->toString(true));
        $this->assertSame('int(42)', $debug->toString(42));
        $this->assertSame('float(1.5)', $debug->toString(1.5));
        $this->assertStringEndsWith('"abc"', $debug->toString('abc'));
    }

    public function testAsciiStringHasNoEncodingLabel(): void {
        $this->assertSame('string(3) "abc"', (new Debug())->toString('abc'));
    }

    public function testNonAsciiStringShowsEncoding(): void {
        $debug = new Debug();

        $this->assertSame("string(5; UTF-8) \"caf\xc3\xa9\"", $debug->toString("caf\xc3\xa9"));
        $this->assertStringStartsWith('string(4; Windows-1252) ', $debug->toString("caf\xe9"));
    }

    public function testFormatsErrorExceptionWithSeverity(): void {
        $output = (new Debug())->toString(new ErrorException('Something broke', 0, E_WARNING));

        $this->assertStringStartsWith('ErrorException {', $output);
        $this->assertMatchesRegularExpression('/Severity\s*: string\(7[^)]*\) "WARNING"/', $output);
        $this->assertStringContainsString('"Something broke"', $output);
    }

    public function testFormatsNonPublicObjectProperties(): void {
        $object = new class {
            private string $secret = 'hidden';
            protected int $count = 3;
        };

        $output = (new Debug())->toString($object);

        $this->assertMatchesRegularExpression('/secret: string\(6[^)]*\) "hidden"/', $output);
        $this->assertStringContainsString('count: int(3)', $output);
    }

    public function testFormatsStreamResourceWithMetadata(): void {
        $stream = fopen('php://memory', 'r');
        $this->assertIsResource($stream);

        try {
            $output = (new Debug())->toString($stream);

            $this->assertStringStartsWith(sprintf('resource(#%d; stream) {', (int) $stream), $output);
            $this->assertMatchesRegularExpression('/Wrapper Type\s*: string\(3\) "PHP"/', $output);
        }
        finally {
            fclose($stream);
        }
    }

}
