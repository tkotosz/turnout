# Database migrations

`Turnout\Database\Migrations` makes a database's tables from the SQL files of a folder: each file
run once, in the order of its name, and recorded in a table of its own, `migrations` (the file's
name without `.sql`, when it ran, in UTC). It works with any PDO driver: the SQL in the files is
the database's own.

```text
migrations/
  001-users.sql
  002-passwords.sql
```

```php
<?php

declare(strict_types=1);

use PDO;
use Turnout\Database\Migrations;

require 'vendor/autoload.php';

$folder = sys_get_temp_dir() . '/migrations-' . bin2hex(random_bytes(4));
mkdir($folder);
file_put_contents("$folder/001-users.sql", 'CREATE TABLE users (id TEXT PRIMARY KEY, name TEXT NOT NULL)');
file_put_contents("$folder/002-emails.sql", 'ALTER TABLE users ADD COLUMN email TEXT');

$pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$migrations = new Migrations($pdo, $folder);

echo 'to run: ', implode(', ', $migrations->pending()), "\n";
echo 'ran: ', implode(', ', $migrations->run()), "\n";
echo 'ran again: ', implode(', ', $migrations->run()) ?: 'nothing', "\n";

array_map(unlink(...), glob("$folder/*.sql") ?: []);
rmdir($folder);
```

```text
to run: 001-users, 002-emails
ran: 001-users, 002-emails
ran again: nothing
```

- **Each file runs in a transaction of its own**, recorded in it. On a database whose schema
  changes are transactional (PostgreSQL, SQLite), a file that fails leaves nothing behind; the
  files after it are not run, and `run()` throws the driver's `PDOException`. MySQL commits a
  schema change on its own: a file there holds one change.
- **A file may hold several statements** where the driver runs them in one call (PostgreSQL,
  SQLite, MySQL).
- **A file that ran is never run again**, and its text is not compared with what ran: a change to
  the schema is a new file.
- `pending()` lists the files not run yet, as `run()` would run them.

A project runs them from a console command (`db:migrate`), before the application starts: in a
container setup, a one-off container the application's container waits for.
