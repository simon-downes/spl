<?php declare(strict_types=1);

namespace spl\tests\database;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use PDO;
use RuntimeException;
use SensitiveParameterValue;
use spl\database\Connection;
use stdClass;

final class ConnectionTest extends TestCase {

    private Connection $db;

    /**
     * Temporary files and directories to remove, files before their directories.
     *
     * @var list<string>
     */
    private array $cleanup = [];

    protected function setUp(): void {
        // SPL_ROOT must stay undefined in tests, otherwise this becomes a file path
        $this->db = new Connection('sqlite://localhost/:memory:');
        $this->db->rawExec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT NOT NULL, age INTEGER)');
    }

    protected function tearDown(): void {
        // remove newest first so files go before the directories that hold them
        foreach (array_reverse($this->cleanup) as $path) {
            if (is_dir($path)) {
                rmdir($path);
            }
            elseif (file_exists($path)) {
                unlink($path);
            }
        }
    }

    private function seed(): void {
        $this->db->execute('INSERT INTO users (name, age) VALUES (?, ?)', ['Alice', 30]);
        $this->db->execute('INSERT INTO users (name, age) VALUES (?, ?)', ['Bob', 25]);
    }

    public function testExecuteReturnsAffectedRowsAndInsertId(): void {
        self::assertSame(1, $this->db->execute('INSERT INTO users (name, age) VALUES (?, ?)', ['Alice', 30]));
        self::assertSame('1', $this->db->insertId());

        $this->db->execute('INSERT INTO users (name, age) VALUES (?, ?)', ['Bob', 25]);

        self::assertSame(2, $this->db->execute('UPDATE users SET age = age + 1'));
    }

    public function testGetRow(): void {
        $this->seed();

        self::assertSame(
            ['id' => 2, 'name' => 'Bob', 'age' => 25],
            $this->db->getRow('SELECT * FROM users WHERE name = ?', ['Bob']),
        );
        self::assertSame([], $this->db->getRow('SELECT * FROM users WHERE name = ?', ['Nobody']));
    }

    public function testGetRowWithNamedParameters(): void {
        $this->seed();

        $row = $this->db->getRow('SELECT name FROM users WHERE age > :age', ['age' => 26]);

        self::assertSame(['name' => 'Alice'], $row);
    }

    public function testGetOne(): void {
        $this->seed();

        self::assertSame(2, $this->db->getOne('SELECT COUNT(*) FROM users'));
        self::assertSame('Alice', $this->db->getOne('SELECT name FROM users WHERE id = ?', [1]));
        self::assertNull($this->db->getOne('SELECT name FROM users WHERE id = ?', [99]));
    }

    public function testGetCol(): void {
        $this->seed();

        self::assertSame(['Alice', 'Bob'], $this->db->getCol('SELECT name FROM users ORDER BY id'));
    }

    public function testGetAll(): void {
        $this->seed();

        self::assertSame(
            [
                ['id' => 1, 'name' => 'Alice'],
                ['id' => 2, 'name' => 'Bob'],
            ],
            $this->db->getAll('SELECT id, name FROM users ORDER BY id'),
        );
    }

    public function testCommitPersistsChanges(): void {
        self::assertTrue($this->db->begin());
        self::assertTrue($this->db->inTransaction());

        $this->seed();

        self::assertTrue($this->db->commit());
        self::assertFalse($this->db->inTransaction());
        self::assertSame(2, $this->db->getOne('SELECT COUNT(*) FROM users'));
    }

    public function testRollbackDiscardsChanges(): void {
        $this->db->begin();
        $this->seed();

        self::assertTrue($this->db->rollback());
        self::assertFalse($this->db->inTransaction());
        self::assertSame(0, $this->db->getOne('SELECT COUNT(*) FROM users'));
    }

    public function testReconnectOpensAFreshConnection(): void {
        self::assertSame(1, $this->db->getOne("SELECT COUNT(*) FROM sqlite_master WHERE name = 'users'"));

        $this->db->reconnect();

        // a new in-memory database has no tables
        self::assertSame(0, $this->db->getOne('SELECT COUNT(*) FROM sqlite_master'));
    }

    /**
     * Parses a URL with makeDSN() without opening a connection, so non-SQLite URLs can be checked.
     */
    private static function makeDSN(string $url): stdClass {
        // the parent constructor opens an in-memory SQLite database; only makeDSN() is used
        $parser = new class ('sqlite://localhost/:memory:') extends Connection {
            public function parse(string $url): stdClass {
                return $this->makeDSN($url);
            }
        };

        return $parser->parse($url);
    }

    public function testMakeDSNDecodesEncodedCredentials(): void {
        $dsn = self::makeDSN('mysql://u%40x:p%2Fs%23s@db.example.com/app');

        self::assertSame('mysql', $dsn->type);
        self::assertSame('u@x', $dsn->user);
        self::assertSame('p/s#s', $dsn->pass);
        self::assertSame('db.example.com', $dsn->host);
        self::assertSame(3306, $dsn->port);
        self::assertSame('app', $dsn->db);
        self::assertSame('mysql:host=db.example.com;port=3306;dbname=app;charset=utf8mb4', $dsn->pdo);
    }

    /**
     * Returns a new temporary file path that tearDown() removes.
     */
    private function tempFile(): string {
        $file = tempnam(sys_get_temp_dir(), 'spl-db-');
        self::assertIsString($file);
        $this->cleanup[] = $file;

        return $file;
    }

    public function testOpensAbsoluteSqlitePath(): void {
        $file = $this->tempFile();

        // $file is absolute, so the URL is sqlite:///tmp/...
        $db = new Connection('sqlite://' . $file);
        $db->rawExec('CREATE TABLE t (v TEXT)');
        $db->execute('INSERT INTO t (v) VALUES (?)', ['stored']);

        self::assertSame('sqlite:' . $file, $db->getDSN()->pdo);
        self::assertSame($file, $db->getDSN()->db);
        self::assertSame('stored', (new Connection('sqlite://' . $file))->getOne('SELECT v FROM t'));
    }

    public function testDecodesSqlitePath(): void {
        $dir = $this->tempFile();
        unlink($dir);
        mkdir($dir);
        $this->cleanup[] = $dir . '/my db.db';

        $db = new Connection('sqlite://' . $dir . '/my%20db.db');
        $db->rawExec('CREATE TABLE t (v TEXT)');

        self::assertFileExists($dir . '/my db.db');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function memoryURLProvider(): array {
        return [
            'with host'    => ['sqlite://localhost/:memory:'],
            'without host' => ['sqlite:///:memory:'],
        ];
    }

    #[DataProvider('memoryURLProvider')]
    public function testMemoryDatabaseForms(string $url): void {
        self::assertSame('sqlite::memory:', (new Connection($url))->getDSN()->pdo);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function missingDatabaseProvider(): array {
        return [
            'absolute' => ['sqlite:///'],
            'relative' => ['sqlite://localhost/'],
        ];
    }

    #[DataProvider('missingDatabaseProvider')]
    public function testRejectsSqliteURLWithoutDatabase(string $url): void {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('No database name specified');

        new Connection($url);
    }

    public function testRejectsFourSlashSqliteURL(): void {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Invalid database configuration');

        self::makeDSN('sqlite:////abs/path.db');
    }

    /**
     * URLs that parse_url() rejects, and the URL the error message should show.
     *
     * @return array<string, array{string, string}>
     */
    public static function unparseableURLProvider(): array {
        return [
            'slash in password'      => ['mysql://user:p/ss@host/db', 'mysql://user:<password>@host/db'],
            'hash in password'       => ['mysql://user:p#ss@host/db', 'mysql://user:<password>@host/db'],
            'bad port'               => ['mysql://u:p@ss@host:abc/db', 'mysql://u:<password>@host:abc/db'],
            'empty host'             => ['mysql://u:p@/db', 'mysql://u:<password>@/db'],
            'no host or at'          => ['mysql://root:p/ss', 'mysql://root:<password>'],
            'no password, bad port'  => ['mysql://user@host:abc/db', 'mysql://user@host:abc/db'],
            'no credentials'         => ['sqlite:////abs/path.db', 'sqlite:////abs/path.db'],
        ];
    }

    #[DataProvider('unparseableURLProvider')]
    public function testInvalidURLErrorMasksPassword(string $url, string $shown): void {
        try {
            new Connection($url);
            self::fail('Expected RuntimeException');
        }
        catch (RuntimeException $e) {
            self::assertSame("Invalid database configuration: {$shown}", $e->getMessage());
        }
    }

    /**
     * PHP only records trace arguments with zend.exception_ignore_args off (its built-in default).
     */
    #[RunInSeparateProcess]
    public function testTraceArgumentsRedactTheURL(): void {
        ini_set('zend.exception_ignore_args', '0');

        try {
            new Connection('mysql://user:p/ss@host/db');
            self::fail('Expected RuntimeException');
        }
        catch (RuntimeException $e) {
            $frames = [];
            foreach ($e->getTrace() as $frame) {
                if (($frame['class'] ?? '') === Connection::class) {
                    $frames[$frame['function']] = $frame['args'] ?? [];
                }
            }

            self::assertSame(['makeDSN', '__construct'], array_keys($frames));
            foreach ($frames as $args) {
                self::assertInstanceOf(SensitiveParameterValue::class, $args[0] ?? null);
            }
            self::assertStringNotContainsString('p/ss', $e->getTraceAsString());
            self::assertStringNotContainsString('user:p', $e->getTraceAsString());
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function missingHostProvider(): array {
        return [
            'mysql empty authority'  => ['mysql:///app'],
            'pgsql empty authority'  => ['pgsql:///app'],
            'sqlsrv empty authority' => ['sqlsrv:///app'],
            'mysql no authority'     => ['mysql:app'],
        ];
    }

    #[DataProvider('missingHostProvider')]
    public function testRejectsNetworkURLWithoutHost(string $url): void {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs('No database host specified');

        self::makeDSN($url);
    }

    #[RunInSeparateProcess]
    public function testMemoryDatabaseIsNotPrefixedWithRoot(): void {
        // a directory that doesn't exist, so a prefixed path fails instead of creating a file
        define('SPL_ROOT', sys_get_temp_dir() . '/spl-missing-root-' . bin2hex(random_bytes(4)));

        self::assertSame('sqlite::memory:', (new Connection('sqlite://localhost/:memory:'))->getDSN()->pdo);
    }

    #[RunInSeparateProcess]
    public function testAbsoluteSqlitePathIsNotPrefixedWithRoot(): void {
        define('SPL_ROOT', sys_get_temp_dir() . '/spl-missing-root-' . bin2hex(random_bytes(4)));
        $file = $this->tempFile();

        self::assertSame('sqlite:' . $file, (new Connection('sqlite://' . $file))->getDSN()->pdo);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function hostlessSqlitePathProvider(): array {
        return [
            'relative path' => ['sqlite:db/app.db', '/db/app.db'],
            'relative file' => ['sqlite:app.db', '/app.db'],
        ];
    }

    #[RunInSeparateProcess]
    #[DataProvider('hostlessSqlitePathProvider')]
    public function testHostlessRelativeSqlitePathIsPrefixedWithRoot(string $url, string $suffix): void {
        // a directory that doesn't exist; makeDSN() doesn't open the file
        $root = sys_get_temp_dir() . '/spl-missing-root-' . bin2hex(random_bytes(4));
        define('SPL_ROOT', $root);

        self::assertSame('sqlite:' . $root . $suffix, self::makeDSN($url)->pdo);
    }

    #[RunInSeparateProcess]
    public function testHostlessAbsoluteSqlitePathIsNotPrefixedWithRoot(): void {
        define('SPL_ROOT', sys_get_temp_dir() . '/spl-missing-root-' . bin2hex(random_bytes(4)));

        self::assertSame('sqlite:/var/data/app.db', self::makeDSN('sqlite:/var/data/app.db')->pdo);
    }

    #[RunInSeparateProcess]
    public function testRelativeSqlitePathIsPrefixedWithRoot(): void {
        $root = $this->tempFile();
        unlink($root);
        mkdir($root);
        $this->cleanup[] = $root . '/rel.db';
        define('SPL_ROOT', $root);

        $db = new Connection('sqlite://localhost/rel.db');
        $db->rawExec('CREATE TABLE t (v TEXT)');

        self::assertSame('sqlite:' . $root . '/rel.db', $db->getDSN()->pdo);
        self::assertSame('rel.db', $db->getDSN()->db);
        self::assertFileExists($root . '/rel.db');
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function bindTypeProvider(): array {
        return [
            'false'  => [false, 'integer'],
            'true'   => [true, 'integer'],
            'null'   => [null, 'null'],
            'int'    => [5, 'integer'],
            'string' => ['5', 'text'],
            'float'  => [1.5, 'text'],
        ];
    }

    #[DataProvider('bindTypeProvider')]
    public function testBindsParameterTypes(mixed $value, string $type): void {
        self::assertSame($type, $this->db->getOne('SELECT typeof(?)', [$value]));
    }

    public function testBindsBoolValues(): void {
        $this->db->rawExec('CREATE TABLE flags (name TEXT, active INTEGER)');
        $this->db->execute('INSERT INTO flags (name, active) VALUES (?, ?)', ['off', false]);
        $this->db->execute('INSERT INTO flags (name, active) VALUES (?, ?)', ['on', true]);

        self::assertSame(['off' => 0, 'on' => 1], $this->db->getAssoc('SELECT name, active FROM flags ORDER BY name'));
        self::assertSame('off', $this->db->getOne('SELECT name FROM flags WHERE active = :flag', ['flag' => false]));
    }

    public function testGetInfoForSqlite(): void {
        $this->seed();

        $info = $this->db->getInfo();
        $version = (new PDO('sqlite::memory:'))->getAttribute(PDO::ATTR_SERVER_VERSION);

        self::assertSame('sqlite', $info['driver']);
        self::assertSame($version, $info['server']);
        self::assertSame($version, $info['client']);
        self::assertSame('sqlite::memory:', $info['dsn']->pdo);
        self::assertSame(3, $info['stats']->query_count);
    }

    public function testGetInfoAppendsServerInfoForOtherDrivers(): void {
        // SQLite doesn't support ATTR_SERVER_INFO, so stub it and pretend to be MySQL
        $db = new class ('sqlite://localhost/:memory:') extends Connection {
            public function reconnect(): void {
                $this->pdo = new class ('sqlite::memory:') extends PDO {
                    public function getAttribute(int $attribute): mixed {
                        return $attribute === PDO::ATTR_SERVER_INFO ? 'Uptime: 42' : parent::getAttribute($attribute);
                    }
                };
            }

            public function setType(string $type): void {
                $this->dsn->type = $type;
            }
        };
        $db->setType(Connection::TYPE_MYSQL);

        $version = (new PDO('sqlite::memory:'))->getAttribute(PDO::ATTR_SERVER_VERSION);

        self::assertSame("{$version}: Uptime: 42", $db->getInfo()['server']);
    }

}
