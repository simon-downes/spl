<?php declare(strict_types=1);

namespace spl\tests\util;

use LogicException;
use PHPUnit\Framework\TestCase;
use spl\util\Config;

final class ConfigTest extends TestCase {

    private Config $config;

    protected function setUp(): void {
        $this->config = new Config([
            'name' => 'app',
            'database' => [
                'host' => 'localhost',
                'port' => 3306,
                'options' => ['timeout' => 5],
            ],
        ]);
    }

    public function testGetReturnsTopLevelValue(): void {
        self::assertSame('app', $this->config->get('name'));
    }

    public function testGetResolvesDotNotation(): void {
        self::assertSame('localhost', $this->config->get('database.host'));
        self::assertSame(3306, $this->config->get('database.port'));
        self::assertSame(5, $this->config->get('database.options.timeout'));
        self::assertSame(['timeout' => 5], $this->config->get('database.options'));
    }

    public function testGetReturnsDefaultForMissingKey(): void {
        self::assertNull($this->config->get('database.user'));
        self::assertSame('root', $this->config->get('database.user', 'root'));
        self::assertSame('x', $this->config->get('missing.deeply.nested', 'x'));
    }

    public function testHas(): void {
        self::assertTrue($this->config->has('database.host'));
        self::assertFalse($this->config->has('database.user'));
    }

    public function testArrayAccessReads(): void {
        self::assertSame('localhost', $this->config['database.host']);
        self::assertTrue(isset($this->config['database.port']));
        self::assertFalse(isset($this->config['database.user']));
    }

    public function testIsImmutable(): void {
        $this->expectException(LogicException::class);
        $this->config['name'] = 'other';
    }

    public function testLoadReadsPhpFile(): void {
        $file = tempnam(sys_get_temp_dir(), 'spl-config-');
        self::assertIsString($file);

        try {
            file_put_contents($file, "<?php return ['app' => ['debug' => true]];");
            self::assertTrue(Config::load($file)->get('app.debug'));
        }
        finally {
            unlink($file);
        }
    }

}
