<?php

declare(strict_types=1);

namespace Example\Tests\Unit\Application\CreateUser;

use Example\Application\CreateUser\Component\CheckName;
use Example\Application\CreateUser\Data\NewUser;
use Example\Application\CreateUser\Error\Problem;
use PHPUnit\Framework\TestCase;

/** A step on its own: made with `new`, called with what it takes. */
final class CheckNameTest extends TestCase
{
    public function testANameOfTwoCharactersIsOne(): void
    {
        self::assertSame('al', new CheckName()(new NewUser('al')));
    }

    public function testAShorterOneIsAProblem(): void
    {
        self::assertEquals(new Problem('at least 2 characters'), new CheckName()(new NewUser('a')));
    }
}
