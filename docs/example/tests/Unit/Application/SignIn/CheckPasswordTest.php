<?php

declare(strict_types=1);

namespace Example\Tests\Unit\Application\SignIn;

use Example\Application\SignIn\Component\CheckPassword;
use Example\Application\SignIn\Data\NameAndPassword;
use Example\Domain\WrongCredentials;
use Example\Infrastructure\InMemoryPasswords;
use PHPUnit\Framework\TestCase;

/** The rule: a wrong name and a wrong password are the same WrongCredentials. */
final class CheckPasswordTest extends TestCase
{
    public function testTheRightPasswordGivesTheName(): void
    {
        $check = new CheckPassword(InMemoryPasswords::of(['ada' => 'correct horse']));

        self::assertSame('ada', $check(new NameAndPassword('ada', 'correct horse')));
        self::assertEquals(new WrongCredentials('ada'), $check(new NameAndPassword('ada', 'wrong')));
        self::assertEquals(new WrongCredentials('bob'), $check(new NameAndPassword('bob', 'correct horse')));
    }
}
