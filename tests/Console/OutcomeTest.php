<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use LogicException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Turnout\Console\Message;
use Turnout\Console\Outcome;
use Turnout\Console\Table;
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
        $three = Outcome::text('a')->with(Tone::Note, 'b')->with(Tone::Warning, 'c');
        self::assertCount(3, $three->messages, 'each kept');
    }

    public function testLinesGivenByNameAreALineEach(): void
    {
        $named = ['first' => 'one', 'second' => 'two'];

        foreach ([Outcome::text(...$named), Outcome::success(...$named), Outcome::failure(...$named)] as $outcome) {
            self::assertSame(['one', 'two'], $outcome->messages[0]->lines ?? null);
        }
        self::assertSame(['one', 'two'], Outcome::text()->with(Tone::Note, ...$named)->messages[1]->lines ?? null);
    }

    public function testATableIsDataWithExitCodeZeroKeptByWith(): void
    {
        $table = new Table(['name'], [['ada']]);

        self::assertEquals(new Outcome(0, [], $table), Outcome::table($table));
        self::assertSame($table, Outcome::table($table)->with(Tone::Note, '1 user')->table);
        self::assertSame($table, Outcome::table($table)->exitingWith(3)->table);
    }

    public function testExitingWithGivesAnotherCodeKeepingTheMessages(): void
    {
        self::assertEquals(
            new Outcome(3, [new Message(Tone::Error, ['Not logged in'])]),
            Outcome::failure('Not logged in')->exitingWith(3),
        );
        self::assertSame(0, Outcome::failure('x')->exitingWith(0)->code);
        self::assertSame(125, Outcome::failure('x')->exitingWith(125)->code);
    }

    #[TestWith([-1])]
    #[TestWith([126])]
    #[TestWith([130])]
    #[TestWith([255])]
    public function testAnExitCodeTheShellOwnsIsRefused(int $code): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            "An exit code is between 0 and 125 (126 and up are the shell's, 130 is Ctrl+C), not $code",
        );

        Outcome::failure('x')->exitingWith($code);
    }

    public function testAProgramsExitCodeIsPassedThroughTheShellsIncluded(): void
    {
        self::assertEquals(
            new Outcome(255, [new Message(Tone::Note, ['ssh ended'])]),
            new Outcome(0, [new Message(Tone::Note, ['ssh ended'])])->passingThrough(255),
        );
        self::assertSame(0, Outcome::text()->passingThrough(0)->code);
        self::assertSame(127, Outcome::text()->passingThrough(127)->code, 'not found');
        self::assertSame(137, Outcome::text()->passingThrough(137)->code, 'killed by SIGKILL');
    }

    #[TestWith([-1])]
    #[TestWith([256])]
    public function testACodeNoProcessCanGiveIsNotPassedThrough(int $code): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("A program's exit code is between 0 and 255, not $code");

        Outcome::text()->passingThrough($code);
    }
}
