<?php

declare(strict_types=1);

namespace Turnout\Tests\Console\Scratchpad;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Turnout\Console\Tools\Scratchpad\ShellScratchpad;
use Turnout\Viewer\Document;
use Turnout\Viewer\Thrown;

/** Pieces of code run by `turnout shell --execute --json`, in a copy of the shell's project (ScratchedProject). */
final class ShellScratchpadTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = ScratchedProject::make();
    }

    protected function tearDown(): void
    {
        ScratchedProject::remove($this->root);
        // what reading the projects' .env put (ShellScratchpad::offered), taken back for the next tests
        foreach (['APP_ENV', 'SYMFONY_DOTENV_VARS', 'SYMFONY_DOTENV_PATH'] as $name) {
            unset($_ENV[$name], $_SERVER[$name]);
        }
    }

    public function testOfferedInAProjectWithTheTurnoutCommandOutsideProduction(): void
    {
        $production = ScratchedProject::make('prod');
        $bare = ScratchedProject::make();
        unlink("$bare/vendor/bin/turnout");
        try {
            self::assertTrue(ShellScratchpad::offered($this->root));
            self::assertFalse(ShellScratchpad::offered($production), 'never in production');
            self::assertFalse(ShellScratchpad::offered($bare), 'no vendor/bin/turnout');
        } finally {
            ScratchedProject::remove($production);
            ScratchedProject::remove($bare);
        }
    }

    public function testOffersTheServicesFilesTheProjectHasBesideItsOwn(): void
    {
        touch("$this->root/config/services.seeded.php");
        touch("$this->root/tests/services-slow.php");
        touch("$this->root/tests/other.php");

        self::assertSame(
            ['tests/services.php', 'tests/services-slow.php', 'config/services.seeded.php'],
            new ShellScratchpad($this->root)->servicesFiles(),
        );
        unlink("$this->root/tests/services.php");
        self::assertSame(
            ['tests/services-slow.php', 'config/services.seeded.php'],
            new ShellScratchpad($this->root)->servicesFiles(),
        );
    }

    public function testRunsAPieceOfCodeOnTheProjectsContainerItsRunsGiven(): void
    {
        $result = new ShellScratchpad($this->root)->run('run(Visit::class, new Visitor("ada"))', null);

        self::assertNull($result->thrown);
        self::assertIsString($result->html);
        self::assertStringContainsString('<span class=sf-dump-num>3</span>', $result->html, 'ada visited twice');
        self::assertStringStartsWith('Visit  CheckName ✓ › CountVisit ✓  ', $result->output);
        self::assertSame(
            ['turnout.trace/1', 'turnout.pipeline/1'],
            array_map(self::format(...), $result->documents),
            'the run kept, and the pipeline it ran on',
        );
        self::assertStringStartsWith("$this->root/var/traces/visit/", $result->documents[0]->file);
        self::assertDirectoryDoesNotExist("$this->root/" . ShellScratchpad::RUNS, 'kept where the project keeps them');
    }

    public function testWithAServicesFileTheRunsAreKeptWhereItsTracesSay(): void
    {
        $result = new ShellScratchpad($this->root)->run('run(Visit::class, new Visitor("ada"))', 'tests/services.php');

        self::assertIsString($result->html);
        self::assertStringContainsString('<span class=sf-dump-num>1</span>', $result->html, 'no visits yet');
        self::assertSame(['turnout.trace/1', 'turnout.pipeline/1'], array_map(self::format(...), $result->documents));
        self::assertStringStartsWith("$this->root/" . ShellScratchpad::RUNS . '/', $result->documents[0]->file);
        self::assertDirectoryDoesNotExist("$this->root/var/traces");
    }

    public function testGivesWhatTheCodeThrew(): void
    {
        $result = new ShellScratchpad($this->root)->run("echo 'before';\nthrow new LogicException('not today');", null);

        self::assertNull($result->html);
        self::assertSame("before\n", $result->output, 'PsySH ends what was printed with a new line');
        self::assertEquals(new Thrown('LogicException', 'not today', 'scratch', 2), $result->thrown);
    }

    public function testSaysWhatTheCodeExitedWith(): void
    {
        $result = new ShellScratchpad($this->root)->run('exit(3)', null);

        self::assertNull($result->html);
        self::assertNull($result->thrown);
        self::assertSame("Exited with code 3.\n", $result->output);
    }

    public function testWhatTheCodeWroteItselfComesBeforeWhatItPrinted(): void
    {
        $result = new ShellScratchpad($this->root)->run(
            'fwrite(STDOUT, "out "); fwrite(STDERR, "err"); echo "echoed "; 1',
            null,
        );

        self::assertSame("out echoed \nerr", $result->output);
        self::assertIsString($result->html);
    }

    public function testACommandGivingNoAnswerSaysSo(): void
    {
        file_put_contents("$this->root/vendor/bin/turnout", "<?php\n\necho \"not here\\n\";\nexit(1);\n");

        $result = new ShellScratchpad($this->root)->run('1', null);

        self::assertNull($result->html);
        self::assertSame("not here\n", $result->output);
        self::assertEquals(
            new Thrown(
                'RuntimeException',
                'turnout shell gave no answer: what it wrote is under the code',
                'scratch',
                1,
            ),
            $result->thrown,
        );
    }

    public function testCodeRunningTooLongIsStopped(): void
    {
        $result = new ShellScratchpad($this->root, seconds: 1)->run('sleep(10)', null);

        self::assertEquals(
            new Thrown('RuntimeException', 'Stopped: the code ran longer than 1 seconds', 'scratch', 1),
            $result->thrown,
        );
    }

    public function testCodeGoingOnWhenAskedToStopIsKilled(): void
    {
        if (!function_exists('pcntl_signal')) {
            self::markTestSkipped('needs pcntl, to handle SIGTERM in the code');
        }
        $started = microtime(true);

        $result = new ShellScratchpad($this->root, seconds: 1)->run(
            'pcntl_async_signals(true); pcntl_signal(SIGTERM, fn () => null); while (true) { usleep(10_000); }',
            null,
        );

        self::assertEquals(
            new Thrown('RuntimeException', 'Stopped: the code ran longer than 1 seconds', 'scratch', 1),
            $result->thrown,
        );
        self::assertLessThan(1 + ShellScratchpad::GRACE + 3, microtime(true) - $started, 'killed after the grace');
    }

    public function testAServicesFileItDoesNotOfferIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ShellScratchpad($this->root)->run('1', 'config/services.php');
    }

    public function testTheNewestFoldersOfRunsAreKept(): void
    {
        $runs = "$this->root/" . ShellScratchpad::RUNS;
        for ($i = 10; $i < 10 + ShellScratchpad::RUNS_KEPT; $i++) {
            mkdir("$runs/20200101-0000$i-000000-abcd/visit", 0777, true);
            touch("$runs/20200101-0000$i-000000-abcd/visit/a.json");
        }
        mkdir("$runs/kept-by-hand");

        new ShellScratchpad($this->root)->run('run(Visit::class, new Visitor("ada"))', 'tests/services.php');

        $folders = glob("$runs/*", GLOB_ONLYDIR) ?: [];
        self::assertCount(ShellScratchpad::RUNS_KEPT + 1, $folders);
        self::assertNotContains("$runs/20200101-000010-000000-abcd", $folders, 'the oldest');
        self::assertContains("$runs/kept-by-hand", $folders, 'not one of the scratchpad\'s');
    }

    public function testPiecesAreKeptInTheProjectsVarScratch(): void
    {
        $scratchpad = new ShellScratchpad($this->root);

        $scratchpad->save('visit', 'run(Visit::class, new Visitor("ada"))');

        self::assertFileExists("$this->root/var/scratch/visit.php");
        self::assertSame(['visit'], array_column($scratchpad->saved(), 'name'));
        self::assertSame('run(Visit::class, new Visitor("ada"))', $scratchpad->load('visit'));
    }

    private static function format(Document $document): mixed
    {
        return is_object($document->data) ? ($document->data->format ?? null) : null;
    }
}
