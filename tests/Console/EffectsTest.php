<?php

declare(strict_types=1);

namespace Turnout\Tests\Console\Effects;

use Generator;
use LogicException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Tester\CommandTester;
use Turnout\Console\AnswersQuestions;
use Turnout\Console\Command;
use Turnout\Console\InputClass;
use Turnout\Console\Outcome;
use Turnout\Console\PipelineCommand;
use Turnout\Console\SomethingBroke;
use Turnout\Console\Terminal;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Effects;
use Turnout\Pipeline\Pipeline;
use Turnout\Pipeline\Progress;
use Turnout\Tests\Console\NoArguments;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;
use TypeError;

final class EffectsTest extends TestCase
{
    private ?string $folder = null;

    protected function tearDown(): void
    {
        if ($this->folder !== null) {
            exec('rm -rf ' . escapeshellarg($this->folder));
        }
    }

    public function testAQuestionIsAskedOnTheTerminalAndTheAnswerGoesBackIntoTheStep(): void
    {
        $tester = self::tester();
        $tester->setInputs(['yes']);

        self::assertSame(0, $tester->execute(['names' => 'ada,alan']));
        $display = $tester->getDisplay();
        self::assertStringContainsString('* ada', $display);
        self::assertStringContainsString('Delete these 2 users?', $display);
        self::assertStringContainsString('[OK] Deleted ada, alan', $display);
    }

    public function testNoIsTheStepsOwnError(): void
    {
        $tester = self::tester();
        $tester->setInputs(['no']);

        self::assertSame(2, $tester->execute(['names' => 'ada']));
        self::assertStringContainsString('not confirmed: answer yes, or pass --yes', $tester->getDisplay());
    }

    public function testYesAnswersWithoutAskingAndWithoutATerminalNothingAnswers(): void
    {
        $tester = self::tester();
        self::assertSame(0, $tester->execute(['names' => 'ada', '--yes' => true], ['interactive' => false]));
        self::assertStringNotContainsString('Delete these', $tester->getDisplay());
        self::assertSame(0, self::tester()->execute(['names' => 'ada', '-y' => true]), 'its shortcut');

        $tester = self::tester();
        self::assertSame(2, $tester->execute(['names' => 'ada'], ['interactive' => false]));
        self::assertStringNotContainsString('Delete these', $tester->getDisplay());
        self::assertStringContainsString('pass --yes', $tester->getDisplay());
    }

    public function testProgressIsDrawnOnTheErrorOutput(): void
    {
        $tester = self::tester();
        $tester->execute(['names' => 'ada,alan,grace', '--yes' => true], ['capture_stderr_separately' => true]);

        self::assertStringContainsString('Deleting 3/3 [============================] 100%', $tester->getErrorOutput());
        self::assertStringNotContainsString('Deleting', $tester->getDisplay(), 'not on the standard output');
    }

    public function testTheFrameworkGivesNoYesTheCommandDeclaresItsOwn(): void
    {
        $asking = new PipelineCommand(
            new Command('asking', 'Asking'),
            Pipeline::for(NoArguments::class)->pipe(static fn (NoArguments $i): Outcome => Outcome::success('ok')),
            InputClass::of(NoArguments::class),
            questions: new class implements AnswersQuestions {
                public function answers(Terminal $terminal, object $input): array
                {
                    return [];
                }
            },
        );

        self::assertFalse($asking->getDefinition()->hasOption('yes'), 'none for a command answering questions');
        self::assertTrue(self::command()->getDefinition()->hasOption('yes'), "the input's own");
        self::assertSame('y', self::command()->getDefinition()->getOption('yes')->getShortcut());
    }

    public function testTheQuestionIsAskedOnTheErrorOutputTheDataKeptApart(): void
    {
        $tester = self::tester();
        $tester->setInputs(['yes']);

        self::assertSame(
            0,
            $tester->execute(['names' => 'ada,alan', '--format' => 'json'], ['capture_stderr_separately' => true]),
        );
        self::assertStringContainsString('* ada', $tester->getErrorOutput());
        self::assertStringContainsString('Delete these 2 users?', $tester->getErrorOutput());
        self::assertStringNotContainsString('ada', $tester->getDisplay());
        self::assertStringNotContainsString('Delete these', $tester->getDisplay());
    }

    public function testAKeptRunShowsTheQuestionAndItsAnswer(): void
    {
        $this->folder = sys_get_temp_dir() . '/turnout-effects-' . bin2hex(random_bytes(4));
        $traces = new Traces($this->folder, Keep::Every, values: true);
        $tester = self::tester($traces);
        $tester->setInputs(['yes']);
        $tester->execute(['names' => 'ada']);

        $run = $traces->runs('Delete users')[0] ?? null;
        self::assertNotNull($run);
        $trace = $traces->trace('Delete users', $run['id']);
        $asked = array_values(array_filter(
            $trace['events'] ?? [],
            static fn (array $e): bool => $e['event'] === 'asked',
        ));
        self::assertSame([true], array_map(static fn (array $e): mixed => $e['answer']['full'] ?? null, $asked));
        self::assertCount(
            1,
            array_filter($trace['events'] ?? [], static fn (array $e): bool => $e['event'] === 'progress'),
        );
    }

    public function testAnAnswerThatBreaksSaysWhereAndAForgottenMarkSaysWhatIsMissing(): void
    {
        self::assertEquals(
            Outcome::failure('Something broke in Delete: terminal gone'),
            new SomethingBroke()(new BrokenPipe(new RuntimeException('terminal gone'), Delete::class)),
        );
        self::assertEquals(
            Outcome::failure('Something broke in Remove users: terminal gone'),
            new SomethingBroke()(new BrokenPipe(new RuntimeException('terminal gone'), Delete::class, 'Remove users')),
            'by its name, when it has one',
        );
        self::assertEquals(
            Outcome::failure(
                'Something broke in Next: Argument #1 must be of type Deleted, Generator given',
                'It was given a generator: mark it #[Effects].',
            ),
            new SomethingBroke()(new BrokenPipe(
                new TypeError('Argument #1 must be of type Deleted, Generator given'),
                'Next',
                null,
                'it was given a generator: mark it #[Effects]',
            )),
        );
    }

    public function testACommandEndingWithAGeneratorThatNeverRanSaysWhatIsMissing(): void
    {
        // @phpstan-ignore turnout.effects (the mistake checked here: PHPStan reports it)
        $pipeline = Pipeline::for(DeleteInput::class)->pipe(
            /** @return Generator<int, Progress, mixed, Outcome> */
            static function (DeleteInput $i): Generator {
                yield new Progress(1);

                return Outcome::success('never');
            },
        );
        $command = new PipelineCommand(
            new Command('forgot', 'Forgot the mark'),
            $pipeline,
            InputClass::of(DeleteInput::class),
        );

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            'forgot: the pipeline gave Generator, not an Outcome: its last step gave a generator that never ran; '
            . 'if it yields effects (progress, questions), mark its __invoke() #[Effects]',
        );
        new CommandTester($command)->execute(['names' => 'ada']);
    }

    private static function command(?Traces $traces = null): PipelineCommand
    {
        $class = new DeleteCommand();

        return new PipelineCommand(
            new Command('users:delete', 'Delete users'),
            $class(),
            InputClass::of(DeleteInput::class),
            $traces,
            null,
            $class,
        );
    }

    private static function tester(?Traces $traces = null): CommandTester
    {
        $application = new Application();
        $application->addCommand(self::command($traces));

        return new CommandTester($application->find('users:delete'));
    }
}
