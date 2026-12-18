<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;
use Turnout\Console\Command;
use Turnout\Console\Console;
use Turnout\Console\InputClass;
use Turnout\Console\NoInput;
use Turnout\Console\Outcome;
use Turnout\Console\PipelineCommand;
use Turnout\Kernel;
use Turnout\Pipeline\Pipeline;
use Turnout\Tests\Fixtures\Project\Greetings;
use Turnout\Tests\Fixtures\Project\Salutation;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

/** The `turnout` command: the framework's tools and a project's console commands, each a pipeline. */
final class ConsoleTest extends TestCase
{
    private const string PROJECT = __DIR__ . '/../Fixtures/Project';

    private const string MISTAKES = __DIR__ . '/../Fixtures/Mistakes';

    public function testInAProjectTheToolsAndTheApplicationsCommandsAreListed(): void
    {
        $tester = self::tester(Console::application(self::PROJECT, self::autoload()));

        self::assertSame(0, $tester->run(['command' => 'list']));
        foreach (['serve', 'view', 'export', 'shell', 'hello:greet'] as $command) {
            self::assertStringContainsString($command, $tester->getDisplay());
        }
        self::assertStringContainsString('Greets someone', $tester->getDisplay(), 'the description of #[Command]');
    }

    public function testOutsideAProjectOnlyTheTools(): void
    {
        $tester = self::tester(Console::application(sys_get_temp_dir(), self::autoload()));

        $tester->run(['command' => 'list']);

        self::assertStringNotContainsString('hello:greet', $tester->getDisplay());
        self::assertStringContainsString('export', $tester->getDisplay());
    }

    public function testACommandRunsItsPipelineOnWhatWasTypedAndWritesTheOutcome(): void
    {
        $tester = self::tester(self::project());

        $code = $tester->run(['command' => 'hello:greet', 'name' => 'ada', '--times' => '2', '-l' => true]);

        self::assertSame(0, $code);
        self::assertSame("HELLO, ADA!\nHELLO, ADA!\n", $tester->getDisplay(), 'text: plain lines, on the output');
    }

    public function testTheClassesItNamesAreMadeByTheContainer(): void
    {
        $tester = self::tester(self::project(new Salutation('Hi')));

        $tester->run(['command' => 'hello:greet']);

        self::assertSame("Hi, world!\n", $tester->getDisplay());
    }

    public function testAnErrorAnsweredAsInvalidIsAUsageErrorOnTheErrorOutput(): void
    {
        $tester = self::tester(self::project());

        $code = $tester->run(['command' => 'hello:greet', '--times' => '0'], ['capture_stderr_separately' => true]);

        self::assertSame(2, $code);
        self::assertSame('', $tester->getDisplay());
        self::assertStringContainsString('[ERROR] times: at least 1, not 0', $tester->getErrorOutput());
    }

    public function testABlocksLinesStayTogether(): void
    {
        $command = new PipelineCommand(
            new Command('check', ''),
            Pipeline::for(NoInput::class)->pipe(
                static fn (NoInput $input): Outcome => Outcome::invalid(['name' => 'too short', 'email' => 'no @']),
            ),
            InputClass::of(NoInput::class),
        );
        $application = new Application();
        $application->addCommand($command);
        $tester = self::tester($application);

        $tester->run(['command' => 'check']);

        self::assertMatchesRegularExpression('/\[ERROR\] name: too short\s*\n\s+email: no @/', $tester->getDisplay());
    }

    public function testWhatCannotBeReadAsItsTypeIsAUsageError(): void
    {
        $tester = self::tester(self::project());

        $code = $tester->run(['command' => 'hello:greet', '--times' => 'many']);

        self::assertSame(2, $code);
        self::assertStringContainsString('--times: The value given is not a valid integer.', $tester->getDisplay());
        self::assertStringContainsString(
            'hello:greet [--times TIMES] [-l|--loud] [--pipeline] [--steps] [--format FORMAT] [--] [<name>]',
            $tester->getDisplay(),
            'the usage line',
        );
    }

    public function testSomethingBrokeFailsSayingWhereAndWhat(): void
    {
        $tester = self::tester(self::project());

        $code = $tester->run(['command' => 'hello:greet', 'name' => 'nobody'], ['capture_stderr_separately' => true]);

        self::assertSame(1, $code);
        self::assertStringContainsString(
            '[ERROR] Something broke in Greetings: nobody is there',
            $tester->getErrorOutput(),
        );
    }

    public function testARunIsKeptUnderThePipelinesNameLabeledWithTheCommand(): void
    {
        $folder = sys_get_temp_dir() . '/turnout-console-' . bin2hex(random_bytes(4));
        $kernel = Kernel::boot(self::PROJECT, [Traces::class => new Traces($folder, Keep::Every, values: true)]);
        $application = new Application();
        $application->addCommands($kernel->commands());

        self::tester($application)->run(['command' => 'hello:greet', 'name' => 'ada']);
        $runs = new Traces($folder)->runs('Greet command');
        $trace = new Traces($folder)->trace('Greet command', $runs[0]['id'] ?? '');
        array_map(unlink(...), glob("$folder/*/*.json") ?: []);
        array_map(rmdir(...), glob("$folder/*", GLOB_ONLYDIR) ?: []);
        rmdir($folder);

        self::assertSame(['hello:greet'], array_column($runs, 'label'));
        self::assertIsArray($trace);
        self::assertSame(
            ['@' => 'GreetInput', 'name' => 'ada', 'times' => 1, 'loud' => false],
            $trace['input']['full'] ?? null,
            'the input object, as data',
        );
    }

    public function testListingMakesNoCommand(): void
    {
        $kernel = Kernel::boot(
            self::PROJECT,
            [Salutation::class => static fn (): Salutation => throw new RuntimeException('not now')],
        );
        $application = new Application();
        $application->addCommands($kernel->commands());

        self::assertSame(0, self::tester($application)->run(['command' => 'list']), 'only #[Command] read');
    }

    public function testTheProjectsPipelinesAreTheApplicationAndEachCommand(): void
    {
        self::assertSame(['Hello API', 'Greet command'], array_keys(Kernel::boot(self::PROJECT)->pipelines()));
    }

    public function testAClassListedWithoutTheAttributeIsRefused(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            "Greetings is listed as a console command, but has no #[Command('name', 'description')]",
        );

        Command::of(Greetings::class);
    }

    public function testACommandTakingANameTakenIsRefused(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            "The console command list: the name is taken (Symfony's own take help, list, completion; "
            . "the turnout tool's serve, view, export, map, runs, run, shell); give it a group, app:list",
        );

        Console::application(self::MISTAKES, self::autoload());
    }

    public function testAPipelineLeavingAnErrorFailsTheCommand(): void
    {
        $application = new Application();
        $application->addCommands(Kernel::boot(self::MISTAKES)->commands());
        $tester = self::tester($application);

        $code = $tester->run(['command' => 'mistakes:unanswered']);

        self::assertSame(1, $code);
        self::assertStringContainsString(
            'mistakes:unanswered: the pipeline gave Turnout\Tests\Fixtures\Mistakes\Missing, not an Outcome: '
            . 'answer every error (pipeError)',
            (string) preg_replace('/\s+/', ' ', $tester->getDisplay()),
        );
    }

    public function testWithStepsTheStepsAreWrittenAsTheyRunOnTheErrorOutput(): void
    {
        $tester = self::tester(self::project());

        $tester->run(
            ['command' => 'hello:greet', 'name' => 'ada', '--steps' => true],
            ['capture_stderr_separately' => true],
        );

        self::assertSame("Hello, ada!\n", $tester->getDisplay(), 'the output as without');
        self::assertMatchesRegularExpression('/^✓ Greetings  \d+\.\d ms$/m', $tester->getErrorOutput());
    }

    public function testWithStepsAnErrorAndWhatAnswersItAreShown(): void
    {
        $tester = self::tester(self::project());

        $tester->run(
            ['command' => 'hello:greet', 'name' => 'ada', '--times' => '0', '--steps' => true],
            ['capture_stderr_separately' => true],
        );

        self::assertStringContainsString('✗ Greetings → TooFew', $tester->getErrorOutput());
        self::assertStringContainsString(
            '✓ closure at GreetCommand.php:21 (answers the error)',
            $tester->getErrorOutput(),
        );
    }

    public function testWithStepsAStepThatThrowsIsShown(): void
    {
        $tester = self::tester(self::project());

        $tester->run(
            ['command' => 'hello:greet', 'name' => 'nobody', '--steps' => true],
            ['capture_stderr_separately' => true],
        );

        self::assertStringContainsString(
            '! Greetings threw RuntimeException: nobody is there',
            $tester->getErrorOutput(),
        );
        self::assertStringContainsString('✓ Something broke (answers the error)', $tester->getErrorOutput());
    }

    public function testAnInputWithItsOwnPipelineOptionIsRefused(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            "own: --pipeline is an option every command has; name the input's option otherwise",
        );

        new PipelineCommand(new Command('own'), Pipeline::for(OwnPipeline::class), InputClass::of(OwnPipeline::class));
    }

    public function testAnInputWithItsOwnStepsOptionIsRefused(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            'own: --steps is an option every command has (its steps written as they run); '
            . "name the input's option otherwise",
        );

        new PipelineCommand(new Command('own', ''), Pipeline::for(OwnSteps::class), InputClass::of(OwnSteps::class));
    }

    /** @return iterable<string, array{class-string, string}> */
    public static function takenNames(): iterable
    {
        yield 'the argument command' => [
            TakenArgument::class,
            'taken: the argument "command" is Symfony\'s application\'s (the command\'s name); '
                . "name the input's argument otherwise",
        ];
        yield 'an option' => [
            TakenOption::class,
            "taken: --quiet is an option of Symfony's application; name the input's option otherwise",
        ];
        yield 'a negation' => [
            TakenNegation::class,
            "taken: --no-ansi is an option of Symfony's application; name the input's option otherwise",
        ];
        yield 'a shortcut' => [
            TakenShortcut::class,
            "taken: -v is a shortcut of Symfony's application; give the input's option another one",
        ];
    }

    /** @param class-string $class */
    #[DataProvider('takenNames')]
    public function testANameSymfonysApplicationHasIsRefusedWhenTheCommandIsMade(string $class, string $message): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($message);

        new PipelineCommand(new Command('taken', ''), Pipeline::for($class), InputClass::of($class));
    }

    private static function project(?Salutation $salutation = null): Application
    {
        $application = new Application();
        $application->addCommands(Kernel::boot(self::PROJECT, [
            Traces::class => null,
            ...($salutation === null ? [] : [Salutation::class => $salutation]),
        ])->commands());

        return $application;
    }

    private static function tester(Application $application): ApplicationTester
    {
        $application->setAutoExit(false);

        return new ApplicationTester($application);
    }

    private static function autoload(): string
    {
        return dirname(__DIR__, 2) . '/vendor/autoload.php';
    }
}
