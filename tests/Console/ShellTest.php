<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;
use Turnout\Console\Console;
use Turnout\Console\Tools\Shell;
use Turnout\Console\Tools\ShellRun;
use Turnout\Pipeline\Observer;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

/**
 * `turnout shell`, on a project of its own (tests/Fixtures/Shell): its classes by their short
 * names, `$container`, `$pipelines` and `run()` at hand, Turnout's values shown as they read,
 * a services file laid over the project's. Most of it through `--execute`; the prompt itself in
 * ShellPromptTest.
 */
final class ShellTest extends TestCase
{
    private const string PROJECT = __DIR__ . '/../Fixtures/Shell';

    private const string APP = 'Turnout\Tests\Fixtures\Shell\App';

    /** @var list<string> files and folders a test made */
    private array $made = [];

    protected function tearDown(): void
    {
        foreach (array_reverse($this->made) as $path) {
            if (is_dir($path)) {
                $files = glob("$path/{,*/,*/*/}*.json", GLOB_BRACE) ?: [];
                array_map(unlink(...), $files);
                array_map(rmdir(...), array_reverse(glob("$path/{*/*,*}", GLOB_BRACE | GLOB_ONLYDIR) ?: []));
                rmdir($path);
            } elseif (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function testRunSumsTheRunUpThenGivesItsResult(): void
    {
        [$code, $display] = self::execute('run(Visit::class, new Visitor("ada"))');

        self::assertSame(0, $code);
        self::assertLessThan(1000.0, self::milliseconds(self::shown('run(Visit::class, new Visitor("ada"))')));
        self::assertSame(
            "Visit  CheckName ✓ › CountVisit ✓  % ms\n"
            . '= ' . self::APP . "\\Greeting {#\n    +name: \"ada\",\n    +visits: 3,\n  }\n",
            $display,
            'the project\'s classes by their short names; its development data: ada visited twice',
        );
    }

    public function testADomainErrorIsMarkedAsTheErrorRails(): void
    {
        [, $display] = self::execute('run(Visit::class, new Visitor("r2d2"))');

        self::assertSame(
            "Visit  CheckName ✗  % ms\n"
            . '= ✗ ' . self::APP . "\\InvalidName {#\n    +name: \"r2d2\",\n    +why: \"letters only\",\n  }\n",
            $display,
        );
    }

    public function testAStageThatThrewIsNamedWithWhereItIsWritten(): void
    {
        [, $display] = self::execute('run(Visit::class, new Visitor("nobody"))');

        self::assertStringStartsWith(
            "Visit  CheckName ✓ › CountVisit ⚡  % ms\n"
            . "  ⚡ CountVisit threw RuntimeException: the visits are down  App/CountVisit.php:16\n"
            . "= ⚡ Turnout\\Pipeline\\BrokenPipe {#\n"
            . '    stage: "' . addslashes(self::APP) . "\\\\CountVisit\",\n"
            . "    at: \"App/CountVisit.php:16\",\n"
            . "    exception: RuntimeException {#\n"
            . "      #message: \"the visits are down\",\n",
            $display,
        );
    }

    public function testAPipelineIsShownAsItsStages(): void
    {
        [, $display] = self::execute(
            '$pipelines->resolve(Turnout\Pipeline\Pipeline::for(Visitor::class, "Checked")'
            . '->pipe(Visit::class)->pipe(new Greet(), "Say hello")->pipeError(new Regret()))',
        );

        self::assertSame(
            "= Turnout\\Pipeline\\Pipeline {#\n"
            . "    name: \"Checked\",\n"
            . "    input: \"Visitor\",\n"
            . "    stages: [\n"
            . "      \"pipeline Visit: Visitor → mixed\",\n"
            . "      \"Say hello: Greeting → string\",\n"
            . "      \"handler Regret: InvalidName → string\",\n"
            . "    ],\n"
            . "  }\n",
            $display,
        );
    }

    public function testAConstructIsShownWithThePipelinesItHolds(): void
    {
        [, $display] = self::execute(
            'Turnout\Pipeline\Pipeline::choose(Visit::class, Turnout\Pipeline\Pipeline::for(Visitor::class, "Other"))',
        );

        self::assertStringContainsString('"choose: mixed → mixed (Visit, Other)"', $display);
    }

    public function testInvalidIsShownByPart(): void
    {
        [, $display] = self::execute(
            'run(Turnout\Pipeline\Pipeline::validateAll(['
            . '"name" => Turnout\Pipeline\Pipeline::for(Visitor::class, "Name")->pipe(CheckName::class), '
            . '"nickname" => Turnout\Pipeline\Pipeline::for(Visitor::class, "Nickname")->pipe(CheckName::class)'
            . ']), new Visitor("r2"))',
        );

        self::assertSame(
            "validate all  validateAll ✗  % ms\n"
            . "= ✗ Turnout\\Pipeline\\Invalid {#\n"
            . '    name: ✗ ' . self::APP . "\\InvalidName {#\n"
            . "      +name: \"r2\",\n      +why: \"letters only\",\n    },\n"
            . '    nickname: ✗ ' . self::APP . "\\InvalidName {#\n"
            . "      +name: \"r2\",\n      +why: \"letters only\",\n    },\n"
            . "  }\n",
            $display,
        );
    }

    public function testRunTakesAPipelineItsStagesByTheirNamesOrThePipelinesTheyHold(): void
    {
        $checked = 'Turnout\Pipeline\Pipeline::for(Visitor::class, "Checked")->pipe(Visit::class)'
            . '->pipe(new Greet(), "Say hello")->pipeError(new Regret())';

        [, $refused] = self::execute("run($checked, new Visitor(\"r2\"))");
        [, $greeted] = self::execute("run($checked, new Visitor(\"ada\"))");
        [, $validated] = self::execute(
            'run(Turnout\Pipeline\Pipeline::validateAll(['
            . '"name" => Turnout\Pipeline\Pipeline::for(Visitor::class, "Name")->pipe(CheckName::class)'
            . ']), new Visitor("ada"))',
        );

        self::assertSame("Checked  Visit ✗ › Regret ✓  % ms\n= \"Sorry, r2.\"\n", $refused);
        self::assertSame("Checked  Visit ✓ › Say hello ✓  % ms\n= \"Hello, ada: visit 3.\"\n", $greeted);
        self::assertStringStartsWith("validate all  Name ✓  % ms\n", $validated, 'the one part it holds');
    }

    public function testAStageHoldingOneThatThrewIsMarkedAsBrokenTheFirstThatThrewNamed(): void
    {
        [, $display] = self::execute(
            'run(Turnout\Pipeline\Pipeline::for(Visitor::class, "Twice")->pipe(Visit::class)'
            . '->pipeError(fn (Turnout\Pipeline\BrokenPipe $broken): string => throw new LogicException("again"), '
            . '"Throw again"), new Visitor("nobody"))',
        );

        self::assertStringStartsWith(
            "Twice  Visit ⚡ › Throw again ⚡  % ms\n"
            . "  ⚡ CountVisit threw RuntimeException: the visits are down  App/CountVisit.php:16\n",
            $display,
        );
    }

    public function testABrokenPipeOfANamedClosureWithAHint(): void
    {
        [, $closure] = self::execute(
            'run(Turnout\Pipeline\Pipeline::for(Visitor::class, "Closed")'
            . '->pipe(fn (Visitor $v): Visitor => throw new RuntimeException("closed"), "Close"), new Visitor("ada"))',
        );
        [, $hinted] = self::execute(
            'run(Turnout\Pipeline\Pipeline::for(Visitor::class, "Hinted")'
            . '->pipe(fn (Visitor $v): Generator => yield $v)->pipe(new CheckName()), new Visitor("ada"))',
        );

        self::assertStringContainsString(
            "= ⚡ Turnout\\Pipeline\\BrokenPipe {#\n    stage: \"Close\",\n    exception: RuntimeException {#",
            $closure,
            'a closure is written where its label says',
        );
        self::assertMatchesRegularExpression(
            '/    at: "App\/CheckName.php:\d+",\n    exception: TypeError \{#.*\n    hint: "[^"]*#\[Effects\]/s',
            $hinted,
        );
    }

    public function testTheContainerIsTheProjectsAsItBoots(): void
    {
        [, $display] = self::execute('[$container->get(Visits::class)->of("ada"), $pipelines::class]');

        self::assertSame("= [\n    2,\n    \"Turnout\\\\Pipelines\",\n  ]\n", $display);
    }

    public function testAServicesFileIsLaidOverTheProjects(): void
    {
        [, $display] = self::execute(
            '$container->get(Visits::class)->of("ada")',
            ['--services' => 'tests/services.php'],
        );

        self::assertSame("= 0\n", $display, 'tests/services.php: no visits yet');
    }

    public function testARunKeptGivesItsId(): void
    {
        $folder = sys_get_temp_dir() . '/turnout-shell-' . bin2hex(random_bytes(4));
        $services = $this->servicesFile(
            '[' . Traces::class . '::class => new ' . Traces::class . '("' . $folder . '", '
            . Keep::class . '::Every, values: true)]',
        );
        $this->made[] = $folder;

        [, $display] = self::execute('run(Visit::class, new Visitor("ada"))', ['--services' => $services]);
        $runs = new Traces($folder)->runs('Visit');

        self::assertCount(1, $runs);
        self::assertSame(ShellRun::LABEL, $runs[0]['label']);
        self::assertStringStartsWith("Visit  CheckName ✓ › CountVisit ✓  % ms  run {$runs[0]['id']}\n", $display);
    }

    public function testTheProjectsObserverIsToldAsPipelinesRunTellsIt(): void
    {
        $folder = sys_get_temp_dir() . '/turnout-shell-' . bin2hex(random_bytes(4));
        $services = $this->servicesFile(
            '[' . Traces::class . '::class => new ' . Traces::class . '("' . $folder . '", '
            . Keep::class . '::Every), ' . Observer::class . '::class => new ' . RunsTold::class . '()]',
        );
        $this->made[] = $folder;
        RunsTold::forget();

        [, $display] = self::execute('run(Visit::class, new Visitor("ada"))', ['--services' => $services]);
        [, , $id] = RunsTold::told()[0] ?? [null, null, null];

        self::assertSame([['started', 'Visit', $id], ['ended', 'value', true]], RunsTold::told());
        self::assertIsString($id);
        self::assertStringStartsWith("Visit  CheckName ✓ › CountVisit ✓  % ms  run $id\n", $display);
    }

    public function testWithoutTracesTheRunHasNoId(): void
    {
        $services = $this->servicesFile('[' . Observer::class . '::class => new ' . RunsTold::class . '()]');
        RunsTold::forget();

        [, $display] = self::execute('run(Visit::class, new Visitor("r2d2"))', ['--services' => $services]);

        self::assertSame([['started', 'Visit', null], ['ended', 'error', false]], RunsTold::told());
        self::assertStringStartsWith("Visit  CheckName ✗  % ms\n", $display);
    }

    public function testARunNotKeptGivesNoId(): void
    {
        $folder = sys_get_temp_dir() . '/turnout-shell-' . bin2hex(random_bytes(4));
        $services = $this->servicesFile(
            '[' . Traces::class . '::class => new ' . Traces::class . '("' . $folder . '")]',
        );
        $this->made[] = $folder;

        [, $failed] = self::execute('run(Visit::class, new Visitor("nobody"))', ['--services' => $services]);
        [, $display] = self::execute('run(Visit::class, new Visitor("ada"))', ['--services' => $services]);

        self::assertStringContainsString('  run ', $failed, 'kept: it failed');
        self::assertStringStartsWith(
            "Visit  CheckName ✓ › CountVisit ✓  % ms\n",
            $display,
            'only failures kept: none of the runs kept before is this one',
        );
    }

    public function testAStepsQuestionsAreAnsweredOnTheTerminalItsProgressShown(): void
    {
        $tester = self::tester();
        $tester->setInputs(['yes']);

        $tester->run(
            ['command' => 'shell', '--execute' => 'run(Forget::class, new Visitor("ada"))'],
            ['interactive' => true, 'decorated' => false],
        );

        self::assertStringContainsString("Forget ada's visits? (yes/no) [no]:", $tester->getDisplay());
        self::assertStringContainsString('Forgetting 1/1 [', $tester->getDisplay());
        self::assertStringEndsWith("= \"forgot ada\"\n", $tester->getDisplay());
    }

    public function testWithoutATerminalNobodyAnswers(): void
    {
        [, $display] = self::execute('run(Forget::class, new Visitor("ada"))');

        self::assertSame("Forget  ForgetVisits ✓  % ms\n= \"kept ada\"\n", $display);
    }

    public function testTheProjectsPsyshFileApplies(): void
    {
        $folder = (string) getcwd();
        chdir(self::PROJECT);
        try {
            [, $display] = self::execute('["ada"]');
        } finally {
            chdir($folder);
        }

        self::assertSame("= [\n    0 => \"ada\",\n  ]\n", $display, 'its .psysh.php shows the keys of a list');
    }

    public function testInColorsWhenTheOutputHasThem(): void
    {
        $colored = self::tester();
        $colored->run(['command' => 'shell', '--execute' => '"ada"'], ['interactive' => false, 'decorated' => true]);

        self::assertStringStartsWith("\e[90m= \e[39m\e[32m\"", $colored->getDisplay(), 'in PsySH\'s styles');
        self::assertSame("= \"ada\"\n", self::execute('"ada"')[1], 'none without');
    }

    public function testCodeThatThrowsFails(): void
    {
        [$code, $display] = self::execute('throw new RuntimeException("not today")');

        self::assertSame(1, $code);
        self::assertStringContainsString('RuntimeException  not today.', $display);
    }

    public function testExitEndsWithItsCode(): void
    {
        [$code] = self::execute('exit(3)');

        self::assertSame(3, $code);
    }

    public function testAServicesFileThatIsNotThereIsRefused(): void
    {
        [$code, $display] = self::execute('1', ['--services' => 'tests/nothing.php']);

        self::assertSame(1, $code);
        self::assertStringContainsString('--services: there is no file tests/nothing.php', self::oneLine($display));
    }

    public function testAServicesFileReturningSomethingElseIsRefused(): void
    {
        foreach (['"nothing"', '[1 => "Visits"]', '["Visits" => 3]'] as $returned) {
            [$code, $display] = self::execute('1', ['--services' => $this->servicesFile($returned)]);

            self::assertSame(1, $code, $returned);
            self::assertStringContainsString(
                'returns the definitions to lay over config/services.php, an array: '
                . '[Users::class => InMemoryUsers::class, Traces::class => null, …]',
                self::oneLine($display),
                $returned,
            );
        }
    }

    public function testOutsideAProjectItSaysSo(): void
    {
        $application = Console::application(sys_get_temp_dir(), self::autoload());
        $application->setAutoExit(false);
        $tester = new ApplicationTester($application);
        $tester->run(['command' => 'shell', '--execute' => '1'], ['interactive' => false, 'decorated' => false]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString(
            'No project in ' . sys_get_temp_dir() . ': there is no config/services.php',
            self::oneLine($tester->getDisplay()),
        );
    }

    public function testWithoutPsyshItSaysHowToInstallIt(): void
    {
        $application = new Application();
        $application->setAutoExit(false);
        $application->addCommand(new Shell(self::PROJECT, 'Psy\Not\There'));
        $tester = new ApplicationTester($application);

        $tester->run(['command' => 'shell'], ['decorated' => false]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('composer require --dev psy/psysh', self::oneLine($tester->getDisplay()));
    }

    public function testJsonGivesTheResultAsHtmlWithWhatWasPrinted(): void
    {
        [$exit, $answer] = self::json('echo "counting\\n"; run(Visit::class, new Visitor("r2d2"))');

        self::assertSame(0, $exit);
        self::assertSame(['html', 'output', 'thrown', 'runs', 'exit'], array_keys($answer));
        self::assertIsString($answer['html']);
        self::assertStringContainsString('<pre class=sf-dump', $answer['html'], 'var-dumper\'s HtmlDumper');
        self::assertStringContainsString('Sfdump = window.Sfdump', $answer['html'], 'a page of its own: its script');
        self::assertStringContainsString(
            '&#10007; Turnout\Tests\Fixtures\Shell\App\InvalidName',
            $answer['html'],
            'with the shell\'s casters',
        );
        self::assertIsString($answer['output']);
        self::assertSame(
            "counting\nVisit  CheckName ✗  % ms\n",
            preg_replace('/\d+\.\d\d ms/', '% ms', $answer['output']),
            'what the code printed and run()\'s summary, in the order they came',
        );
        self::assertNull($answer['thrown']);
        self::assertSame([], $answer['runs'], 'the project keeps no runs');
        self::assertSame(0, $answer['exit']);
    }

    public function testJsonGivesTheRunsKeptWithTheirFiles(): void
    {
        $folder = sys_get_temp_dir() . '/turnout-shell-' . bin2hex(random_bytes(4));
        $services = $this->servicesFile(
            '[' . Traces::class . '::class => new ' . Traces::class . '("' . $folder . '", '
            . Keep::class . '::Every, values: true)]',
        );
        $this->made[] = $folder;

        [, $answer] = self::json(
            'run(Visit::class, new Visitor("ada")); run(Visit::class, new Visitor("grace"))',
            ['--services' => $services],
        );
        $runs = new Traces($folder)->runs('Visit');

        self::assertCount(2, $runs);
        self::assertIsArray($answer['runs']);
        self::assertSame(
            [$runs[1]['id'], $runs[0]['id']],
            array_column($answer['runs'], 'id'),
            'in the order they ran',
        );
        self::assertSame(['Visit', 'Visit'], array_column($answer['runs'], 'pipeline'));
        self::assertSame(
            ["$folder/visit/{$runs[1]['id']}.json", "$folder/visit/{$runs[0]['id']}.json"],
            array_column($answer['runs'], 'file'),
        );
        self::assertSame(
            array_fill(0, 2, "$folder/_pipelines/visit-{$runs[0]['version']}.json"),
            array_column($answer['runs'], 'pipelineFile'),
        );
        self::assertFileExists("$folder/_pipelines/visit-{$runs[0]['version']}.json");
    }

    public function testJsonGivesWhatTheCodeThrewOnItsOwnLine(): void
    {
        [$exit, $answer] = self::json("\$visits = 2;\nthrow new LogicException('not today');");

        self::assertSame(1, $exit);
        self::assertNull($answer['html']);
        self::assertSame(
            ['class' => 'LogicException', 'message' => 'not today', 'file' => 'scratch', 'line' => 2],
            $answer['thrown'],
        );
        self::assertSame(1, $answer['exit']);
    }

    public function testJsonGivesWhereTheProjectThrew(): void
    {
        [, $answer] = self::json('$container->get(CountVisit::class)(new Visitor("nobody"))');

        self::assertSame(
            [
                'class' => 'RuntimeException',
                'message' => 'the visits are down',
                'file' => 'App/CountVisit.php',
                'line' => 19,
            ],
            $answer['thrown'],
            'relative to the project',
        );
    }

    public function testJsonGivesAParseErrorOnTheLineOfTheCode(): void
    {
        [$exit, $answer] = self::json("1;\n\$visits = ;");

        self::assertSame(1, $exit);
        self::assertIsArray($answer['thrown']);
        self::assertSame(['scratch', 2], [$answer['thrown']['file'] ?? null, $answer['thrown']['line'] ?? null]);
        self::assertIsString($answer['thrown']['message'] ?? null);
        self::assertStringContainsString('Syntax error', $answer['thrown']['message']);
    }

    public function testJsonGivesNoHtmlForAStatementOrAnExit(): void
    {
        [$ended, $statement] = self::json('unset($visits);');
        [$exited, $exit] = self::json('echo "bye\\n"; exit(3)');

        self::assertSame(0, $ended);
        self::assertNull($statement['html']);
        self::assertNull($statement['thrown']);
        self::assertSame(3, $exited);
        self::assertSame(['html' => null, 'output' => "bye\n", 'thrown' => null, 'runs' => [], 'exit' => 3], $exit);
    }

    public function testJsonGivesWhyTheProjectCouldNotBeBooted(): void
    {
        [$exit, $answer] = self::json('1', ['--services' => 'tests/nothing.php']);

        self::assertSame(1, $exit);
        self::assertIsArray($answer['thrown']);
        self::assertSame(
            ['LogicException', '--services: there is no file tests/nothing.php'],
            [$answer['thrown']['class'] ?? null, $answer['thrown']['message'] ?? null],
        );
    }

    public function testJsonAnswersWhatExecuteRuns(): void
    {
        $tester = self::tester();

        $exit = $tester->run(['command' => 'shell', '--json' => true], ['interactive' => false, 'decorated' => false]);

        self::assertSame(2, $exit);
        self::assertStringContainsString('--json answers what --execute runs', $tester->getDisplay());
    }

    /** A services file of the test's: it returns what is given. */
    private function servicesFile(string $returns): string
    {
        $file = sys_get_temp_dir() . '/turnout-shell-' . bin2hex(random_bytes(4)) . '.php';
        file_put_contents($file, "<?php return $returns;");
        $this->made[] = $file;

        return $file;
    }

    /**
     * The code run with --execute: the exit code, and what was shown, its times and object ids left out.
     *
     * @param array<string, string> $options
     * @return array{int, string}
     */
    private static function execute(string $code, array $options = []): array
    {
        $tester = self::tester();
        $exit = $tester->run(
            ['command' => 'shell', '--execute' => $code, ...$options],
            ['interactive' => false, 'decorated' => false],
        );
        $display = (string) preg_replace(['/\d+\.\d\d ms/', '/\{#\d+/'], ['% ms', '{#'], $tester->getDisplay());

        return [$exit, $display];
    }

    /**
     * The code run with --execute and --json: the exit code, and the answer, one line of JSON.
     *
     * @param array<string, string> $options
     * @return array{int, array<mixed>}
     */
    private static function json(string $code, array $options = []): array
    {
        $tester = self::tester();
        $exit = $tester->run(
            ['command' => 'shell', '--execute' => $code, '--json' => true, ...$options],
            ['interactive' => false, 'decorated' => false],
        );
        $display = $tester->getDisplay();
        self::assertSame(1, substr_count($display, "\n"), "one line: $display");
        $answer = json_decode($display, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($answer);

        return [$exit, $answer];
    }

    /** The code run with --execute: what was shown, as it was. */
    private static function shown(string $code): string
    {
        $tester = self::tester();
        $tester->run(['command' => 'shell', '--execute' => $code], ['interactive' => false, 'decorated' => false]);

        return $tester->getDisplay();
    }

    /** How long the run took, as its summary says. */
    private static function milliseconds(string $display): float
    {
        preg_match('/  ([\d.]+) ms/', $display, $match);

        return isset($match[1]) ? (float) $match[1] : INF;
    }

    /** What an error block says, its lines joined. */
    private static function oneLine(string $text): string
    {
        return (string) preg_replace('/\s+/', ' ', $text);
    }

    private static function tester(): ApplicationTester
    {
        $application = Console::application(self::PROJECT, self::autoload());
        $application->setAutoExit(false);

        return new ApplicationTester($application);
    }

    private static function autoload(): string
    {
        return dirname(__DIR__, 2) . '/vendor/autoload.php';
    }
}
