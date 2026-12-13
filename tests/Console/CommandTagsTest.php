<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use PHPUnit\Framework\TestCase;
use Turnout\Console\Command;
use Turnout\Tests\Fixtures\Tool\Kind;

/** A command's tags: what kind of command it is, shown after its description. */
final class CommandTagsTest extends TestCase
{
    public function testItHasTheTagsGiven(): void
    {
        $command = new Command('db:query', 'One statement', tags: [Kind::Read, 'slow']);

        self::assertTrue($command->has(Kind::Read));
        self::assertTrue($command->has('slow'));
        self::assertFalse($command->has(Kind::Write));
        self::assertFalse($command->has('read'), 'a case is not its value');
    }

    public function testTheDescriptionShowsTheTagsInBrackets(): void
    {
        self::assertSame(
            'One statement [read, slow]',
            new Command('a:b', 'One statement', [Kind::Read, 'slow'])->described(),
        );
        self::assertSame('One statement', new Command('a:b', 'One statement')->described());
        self::assertSame('[write]', new Command('a:b', tags: [Kind::Write])->described());
        self::assertSame(
            'Urgent [3]',
            new Command('a:b', 'Urgent', [Priority::High])->described(),
            'an int-backed case',
        );
    }
}
