<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use PHPUnit\Framework\TestCase;
use Turnout\Console\Message;
use Turnout\Console\Outcome;
use Turnout\Console\Tone;

final class OutcomeTest extends TestCase
{
    public function testEachKindHasItsExitCodeAndTone(): void
    {
        self::assertEquals(new Outcome(0, [new Message(Tone::Text, ['ada', 'alan'])]), Outcome::text('ada', 'alan'));
        self::assertEquals(
            new Outcome(0, [new Message(Tone::Success, ['Signed up grace'])]),
            Outcome::success('Signed up grace'),
        );
        self::assertEquals(
            new Outcome(1, [new Message(Tone::Error, ['No such user'])]),
            Outcome::failure('No such user'),
        );
    }

    public function testInvalidListsTheProblemsByField(): void
    {
        self::assertEquals(
            new Outcome(2, [
                new Message(Tone::Error, ['name: at least 2 characters', 'email: an email address, with an @']),
            ]),
            Outcome::invalid(['name' => 'at least 2 characters', 'email' => 'an email address, with an @']),
        );
    }

    public function testWithAddsAMessageAfterTheOthers(): void
    {
        self::assertEquals(
            new Outcome(0, [new Message(Tone::Text, ['ada']), new Message(Tone::Warning, ['the list is cut at 1'])]),
            Outcome::text('ada')->with(Tone::Warning, 'the list is cut at 1'),
        );
    }
}
