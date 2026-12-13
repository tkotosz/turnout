<?php

declare(strict_types=1);

namespace Turnout\Database;

use PDO;
use PDOException;
use RuntimeException;

/**
 * A database's tables, made by the SQL files of a folder (`migrations/001-users.sql`, …): each file
 * run once, in the order of its name, and recorded in a table of its own, `migrations` (its name,
 * when it ran). Any PDO driver: the SQL in the files is the database's own.
 *
 * Each file runs in a transaction of its own and is recorded in it, so a file that fails leaves
 * nothing behind on a database whose schema changes are transactional (PostgreSQL, SQLite). A file
 * may hold several statements where the driver runs them in one call (PostgreSQL, SQLite, MySQL).
 * Files already run are never run again, and a file's text is not checked against what ran: a
 * change is a new file.
 */
final readonly class Migrations
{
    private const string TABLE = 'CREATE TABLE IF NOT EXISTS migrations '
        . '(name VARCHAR(255) PRIMARY KEY, ran_at VARCHAR(32) NOT NULL)';

    public function __construct(private PDO $pdo, private string $folder)
    {
    }

    /**
     * Runs the files not run yet, in the order of their names.
     *
     * @return list<string> the names of those it ran (without `.sql`), in order
     * @throws PDOException when one fails: its transaction rolled back, the ones after it not run
     * @throws RuntimeException when the folder cannot be listed, or a file cannot be read
     */
    public function run(): array
    {
        $this->pdo->exec(self::TABLE);
        $ran = [];
        foreach (array_diff_key($this->files(), array_flip($this->done())) as $name => $file) {
            $this->runOne($name, $file);
            $ran[] = $name;
        }

        return $ran;
    }

    /**
     * The files not run yet, by name, in order: what `run()` would run.
     *
     * @return list<string>
     * @throws RuntimeException when the folder cannot be listed
     */
    public function pending(): array
    {
        $this->pdo->exec(self::TABLE);

        return array_map(strval(...), array_keys(array_diff_key($this->files(), array_flip($this->done()))));
    }

    /** @return list<string> the names recorded as run */
    private function done(): array
    {
        $names = $this->pdo->query('SELECT name FROM migrations');
        $done = [];
        foreach ($names === false ? [] : $names->fetchAll(PDO::FETCH_COLUMN) as $name) {
            if (is_string($name)) {
                $done[] = $name;
            }
        }

        return $done;
    }

    /** @throws RuntimeException when the file cannot be read */
    private function runOne(string $name, string $file): void
    {
        $sql = @file_get_contents($file);
        if ($sql === false) {
            throw new RuntimeException("Cannot read the migration $file");
        }
        $this->pdo->beginTransaction();
        try {
            $this->pdo->exec($sql);
            $this->pdo->prepare('INSERT INTO migrations (name, ran_at) VALUES (?, ?)')
                ->execute([$name, gmdate('Y-m-d\TH:i:s\Z')]);
            $this->pdo->commit();
        } catch (PDOException $exception) {
            // a driver committing schema changes on its own (MySQL) has no transaction left to roll back
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * @return array<string, string> the folder's `.sql` files by their names (without `.sql`), sorted
     * @throws RuntimeException when the folder cannot be listed
     */
    private function files(): array
    {
        if (!is_dir($this->folder)) {
            throw new RuntimeException("No migrations folder at $this->folder");
        }
        $found = glob("$this->folder/*.sql");
        if ($found === false) {
            throw new RuntimeException("Cannot list the migrations in $this->folder");
        }
        $files = [];
        foreach ($found as $file) {
            $files[basename($file, '.sql')] = $file;
        }
        ksort($files, SORT_STRING);

        return $files;
    }
}
