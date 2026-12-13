<?php

declare(strict_types=1);

namespace Turnout\Tests\Database;

use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Turnout\Database\Migrations;

/** SQL files run once each, in the order of their names, on an SQLite database in memory. */
#[RequiresPhpExtension('pdo_sqlite')]
final class MigrationsTest extends TestCase
{
    private string $folder;

    private PDO $pdo;

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/turnout-migrations-' . bin2hex(random_bytes(4));
        mkdir($this->folder);
        $this->pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob("$this->folder/*") ?: []);
        rmdir($this->folder);
    }

    public function testTheFilesRunInTheOrderOfTheirNamesEachOnce(): void
    {
        file_put_contents("$this->folder/002-names.sql", 'ALTER TABLE things ADD COLUMN name TEXT');
        file_put_contents(
            "$this->folder/001-things.sql",
            'CREATE TABLE things (id INTEGER PRIMARY KEY); CREATE TABLE more (id INTEGER)',
        );
        file_put_contents("$this->folder/notes.txt", 'not a migration');
        $migrations = new Migrations($this->pdo, $this->folder);

        self::assertSame(['001-things', '002-names'], $migrations->pending());
        self::assertSame(['001-things', '002-names'], $migrations->run());
        self::assertSame([], $migrations->run());
        self::assertSame([], $migrations->pending());

        file_put_contents("$this->folder/003-index.sql", 'CREATE INDEX things_name ON things (name)');
        self::assertSame(['003-index'], $migrations->run());
        $this->pdo->exec("INSERT INTO things (id, name) VALUES (1, 'a'); INSERT INTO more (id) VALUES (1)");
        $recorded = $this->pdo->query('SELECT name, ran_at FROM migrations ORDER BY name');
        self::assertNotFalse($recorded);
        /** @var list<array{name: string, ran_at: string}> $rows the table's two text columns */
        $rows = $recorded->fetchAll(PDO::FETCH_ASSOC);
        self::assertSame(['001-things', '002-names', '003-index'], array_column($rows, 'name'));
        self::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $rows[0]['ran_at']);
    }

    public function testAFileThatFailsLeavesNothingBehindAndStopsTheOnesAfterIt(): void
    {
        file_put_contents("$this->folder/001-things.sql", 'CREATE TABLE things (id INTEGER PRIMARY KEY)');
        file_put_contents("$this->folder/002-broken.sql", 'CREATE TABLE half (id INTEGER); CREATE TABLE nonsense (');
        file_put_contents("$this->folder/003-later.sql", 'CREATE TABLE later (id INTEGER)');
        $migrations = new Migrations($this->pdo, $this->folder);

        try {
            $migrations->run();
            self::fail('The broken file ran');
        } catch (PDOException) {
        }

        self::assertFalse($this->pdo->inTransaction());
        self::assertSame(['002-broken', '003-later'], $migrations->pending());
        $tables = $this->pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name");
        self::assertNotFalse($tables);
        self::assertSame(['migrations', 'things'], $tables->fetchAll(PDO::FETCH_COLUMN));
    }

    public function testAMissingFolderIsSaid(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("No migrations folder at $this->folder/nowhere");
        new Migrations($this->pdo, "$this->folder/nowhere")->run();
    }
}
