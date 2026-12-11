<?php

declare(strict_types=1);

namespace Example\Tests\Unit\Application\ImportUsers;

use Example\Application\ImportUsers\Component\AddAll;
use Example\Application\ImportUsers\Data\Import;
use Example\Application\ImportUsers\Data\Row;
use Example\Domain\NameTaken;
use Example\Domain\User;
use Example\Domain\UserNotFound;
use Example\Infrastructure\InMemoryUsers;
use PHPUnit\Framework\TestCase;

/** The rule: a name taken stops the import there, the users before it kept. */
final class AddAllTest extends TestCase
{
    public function testANameTakenStopsTheImportThere(): void
    {
        $users = new InMemoryUsers();
        $users->add(new User('alan', 'alan@example.org'));

        $result = new AddAll($users)(new Import([
            new Row('ada', 'ada@example.com'),
            new Row('alan', 'alan@example.com'),
            new Row('grace', 'grace@example.com'),
        ]));

        self::assertEquals(new NameTaken('alan'), $result);
        self::assertEquals(new User('ada', 'ada@example.com'), $users->find('ada'));
        self::assertEquals(new UserNotFound('grace'), $users->find('grace'));
    }
}
