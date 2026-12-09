<?php

declare(strict_types=1);

namespace Turnout\Tests\Console\Effects;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Console\Attribute\Argument;
use Turnout\Console\AnswersQuestions;
use Turnout\Console\Command;
use Turnout\Console\InputClass;
use Turnout\Console\Outcome;
use Turnout\Console\PipelineCommand;
use Turnout\Console\SomethingBroke;
use Turnout\Console\Terminal;
use Turnout\Pipeline\Answer;
use Turnout\Pipeline\Ask;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\Effect;
use Turnout\Pipeline\Effects;
use Turnout\Pipeline\Pipeline;
use Turnout\Pipeline\Progress;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

final readonly class DeleteInput
{
    public function __construct(#[Argument('The names to delete')] public string $names)
    {
    }
}

/** @implements Effect<bool> */
final readonly class ConfirmDeletion implements Effect
{
    /** @param list<string> $names */
    public function __construct(public array $names)
    {
    }
}

final readonly class NotConfirmed implements DomainError
{
}

final readonly class Delete
{
    /** @return \Generator<int, ConfirmDeletion|Progress, mixed, Outcome|NotConfirmed> */
    #[Effects]
    public function __invoke(DeleteInput $input): \Generator
    {
        $names = explode(',', $input->names);
        $sure = yield from Ask::for(new ConfirmDeletion($names));
        if ($sure !== true) {
            return new NotConfirmed();
        }
        foreach ($names as $i => $name) {
            yield new Progress($i + 1, count($names), 'Deleting');
        }

        return Outcome::success('Deleted ' . implode(', ', $names));
    }
}

/** The command: its pipeline, and how its question is answered on the terminal. */
final readonly class DeleteCommand implements AnswersQuestions
{
    public function answers(Terminal $terminal): array
    {
        return [
            Answer::to(ConfirmDeletion::class, static function (ConfirmDeletion $q) use ($terminal): ?bool {
                $terminal->listing($q->names);

                return $terminal->confirm(sprintf('Delete these %d users?', count($q->names)));
            }),
        ];
    }

    /** @return Pipeline<DeleteInput, Outcome, never> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(DeleteInput::class, 'Delete users')
            ->pipe(new Delete())
            ->pipeError(static fn (NotConfirmed $e): Outcome => Outcome::invalid(['confirm' => 'not confirmed: answer yes, or pass --yes']))
            ->pipeError(new SomethingBroke());
    }
}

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

    public function testOnlyACommandAnsweringQuestionsHasYes(): void
    {
        $plain = new PipelineCommand(new Command('plain', 'Plain'), Pipeline::for(DeleteInput::class)->pipe(static fn (DeleteInput $i): Outcome => Outcome::success('ok')), InputClass::of(DeleteInput::class));

        self::assertFalse($plain->getDefinition()->hasOption('yes'));
        self::assertTrue(self::command()->getDefinition()->hasOption('yes'));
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
        $asked = array_values(array_filter($trace['events'] ?? [], static fn (array $e): bool => $e['event'] === 'asked'));
        self::assertSame([true], array_map(static fn (array $e): mixed => $e['answer']['full'] ?? null, $asked));
        self::assertCount(1, array_filter($trace['events'] ?? [], static fn (array $e): bool => $e['event'] === 'progress'));
    }

    public function testAnAnswerThatBreaksSaysWhereAndAForgottenMarkSaysWhatIsMissing(): void
    {
        self::assertEquals(
            Outcome::failure('Something broke in Delete: terminal gone'),
            new SomethingBroke()(new BrokenPipe(new \RuntimeException('terminal gone'), Delete::class)),
        );
        self::assertEquals(
            Outcome::failure('Something broke in Next: Argument #1 must be of type Deleted, Generator given', 'It was given a generator: mark it #[Effects].'),
            new SomethingBroke()(new BrokenPipe(new \TypeError('Argument #1 must be of type Deleted, Generator given'), 'Next', null, 'it was given a generator: mark it #[Effects]')),
        );
    }

    public function testACommandEndingWithAGeneratorThatNeverRanSaysWhatIsMissing(): void
    {
        // @phpstan-ignore turnout.effects (the mistake checked here: PHPStan reports it)
        $pipeline = Pipeline::for(DeleteInput::class)->pipe(
            /** @return \Generator<int, Progress, mixed, Outcome> */
            static function (DeleteInput $i): \Generator {
                yield new Progress(1);

                return Outcome::success('never');
            },
        );
        $command = new PipelineCommand(new Command('forgot', 'Forgot the mark'), $pipeline, InputClass::of(DeleteInput::class));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('forgot: the pipeline gave Generator, not an Outcome: its last step gave a generator that never ran; if it yields effects (progress, questions), mark its __invoke() #[Effects]');
        new CommandTester($command)->execute(['names' => 'ada']);
    }

    private static function command(?Traces $traces = null): PipelineCommand
    {
        $class = new DeleteCommand();

        return new PipelineCommand(new Command('users:delete', 'Delete users'), $class(), InputClass::of(DeleteInput::class), $traces, null, $class);
    }

    private static function tester(?Traces $traces = null): CommandTester
    {
        $application = new Application();
        $application->addCommand(self::command($traces));

        return new CommandTester($application->find('users:delete'));
    }
}
