<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Exception\RuntimeException;
use Symfony\Component\Console\Tester\CommandTester;
use Turnout\Console\Command;
use Turnout\Console\InputClass;
use Turnout\Console\Outcome;
use Turnout\Console\PipelineCommand;
use Turnout\Pipeline\Pipeline;

/** Arguments with Symfony's `#[Ask]` or `#[AskChoice]`: asked for before the run when not typed. */
final class QuestionsTest extends TestCase
{
    public function testWhatWasNotTypedIsAskedAndTakenAsTyped(): void
    {
        $tester = self::tester();
        $tester->setInputs(['Ada', '3', 'l', 'secret', 'towels', 'tea', '']);

        $code = $tester->execute([]);

        self::assertSame(0, $code);
        self::assertStringContainsString('Ada, 3 nights, room l, code secret, with towels+tea', $tester->getDisplay());
        foreach (['Who stays?', 'How many nights?', 'Which room?', 'The door code?'] as $question) {
            self::assertStringContainsString($question, $tester->getDisplay());
        }
        self::assertStringContainsString(
            '[s] Small',
            $tester->getDisplay(),
            "a backed enum's cases are the choices, each by its value",
        );
    }

    public function testWhatWasTypedIsNotAsked(): void
    {
        $tester = self::tester();
        $tester->setInputs(['secret', '']);

        $tester->execute(['guest' => 'Ada', 'nights' => '3', 'room' => 's']);

        self::assertStringNotContainsString('Who stays?', $tester->getDisplay());
        self::assertStringContainsString('The door code?', $tester->getDisplay());
        self::assertStringContainsString('Ada, 3 nights, room s, code secret, with ', $tester->getDisplay());
    }

    public function testAnAnswerItsTypeCannotTakeIsAskedAgainSayingWhy(): void
    {
        $tester = self::tester();
        $tester->setInputs(['Ada', 'many', '3', 's', 'secret', '']);

        $code = $tester->execute([]);

        self::assertSame(0, $code);
        self::assertStringContainsString('The value given is not a valid integer', $tester->getDisplay());
        self::assertStringContainsString('Ada, 3 nights', $tester->getDisplay());
    }

    public function testWithoutInteractionNothingIsAsked(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Not enough arguments (missing: "guest, nights, room, code")');

        self::tester()->execute([], ['interactive' => false]);
    }

    /** @return iterable<string, array{class-string, string}> */
    public static function mistakes(): iterable
    {
        yield 'an option asked for' => [AskedOption::class, 'AskedOption::$size: an #[Argument] may have one question'];
        yield 'a choice without choices' => [
            ChoiceWithoutChoices::class,
            'ChoiceWithoutChoices::$one: #[AskChoice] needs its choices',
        ];
        yield 'two questions' => [BothQuestions::class, 'BothQuestions::$which: an #[Argument] may have one question'];
        yield 'a list with a default answer' => [
            ListWithDefault::class,
            "ListWithDefault::\$words: an array argument's question has no default",
        ];
    }

    /** @param class-string $class */
    #[DataProvider('mistakes')]
    public function testAQuestionThatCannotBeAskedIsRefusedNamingIt(string $class, string $message): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($message);

        InputClass::of($class);
    }

    private static function tester(): CommandTester
    {
        $command = new PipelineCommand(
            new Command('book', 'Books a room'),
            Pipeline::for(Booking::class)->pipe(static fn (Booking $b): Outcome => Outcome::text(
                "$b->guest, $b->nights nights, room {$b->room->value}, code $b->code, with " . implode('+', $b->extras),
            )),
            InputClass::of(Booking::class),
        );
        $application = new Application();
        $application->addCommand($command);

        return new CommandTester($application->find('book'));
    }
}
