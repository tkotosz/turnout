<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Symfony\Component\Console\Tester\ApplicationTester;
use Turnout\Console\Console;
use Turnout\Console\Tools\KeptRuns;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;
use Turnout\Tests\Word;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

/**
 * `turnout runs` and `turnout run <id>`, in a project of their own: the runs its `Traces` keeps,
 * and the example runs and tries its tests keep (`var/examples/`, `var/tries/<id>/`).
 */
final class RunsTest extends TestCase
{
    private string $project;

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/turnout-runs-' . bin2hex(random_bytes(4));
        mkdir("$this->project/config", recursive: true);
        // the project's runs kept in var/kept: what its Traces says, not var/traces
        file_put_contents(
            "$this->project/config/services.php",
            '<?php return [' . Traces::class . '::class => new ' . Traces::class . '(__DIR__ . "/../var/kept")];',
        );
    }

    protected function tearDown(): void
    {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->project, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->project);
    }

    public function testTheNewestFirstOneLineEachTheExamplesAndTriesMarked(): void
    {
        $ids = $this->keepRuns();

        $tester = self::tester($this->project);

        self::assertSame(0, $tester->run(['command' => 'runs']));
        self::assertSame(
            [
                "✓ {$ids['try']}  Check [try]  value \"try\"  %",
                "✓ {$ids['example']}  Check › A word [example]  value \"example\"  %",
                "✗ {$ids['broke']}  Check  broke in Check the word: RuntimeException: no words today  %",
                "✓ {$ids['passed']}  Check  value \"fine\"  %",
            ],
            self::lines($tester->getDisplay()),
        );
    }

    public function testOnlyTheFailedRunsOrOnlyTheExamples(): void
    {
        $ids = $this->keepRuns();

        $failed = self::tester($this->project);
        $failed->run(['command' => 'runs', '--failed' => true]);
        $examples = self::tester($this->project);
        $examples->run(['command' => 'runs', '--examples' => true]);

        self::assertSame(
            ["✗ {$ids['broke']}  Check  broke in Check the word: RuntimeException: no words today  %"],
            self::lines($failed->getDisplay()),
        );
        self::assertSame(
            ["✓ {$ids['example']}  Check › A word [example]  value \"example\"  %"],
            self::lines($examples->getDisplay()),
        );
    }

    public function testAtMostAsManyAsAskedForSayingThereAreMore(): void
    {
        $this->keepRuns();

        $newest = self::tester($this->project);
        $newest->run(['command' => 'runs', '--limit' => '3']);
        $failed = self::tester($this->project);
        $failed->run(['command' => 'runs', '--limit' => '1', '--failed' => true]);
        $all = self::tester($this->project);
        $all->run(['command' => 'runs', '--limit' => '0']);
        $asMany = self::tester($this->project);
        $asMany->run(['command' => 'runs', '--limit' => '4']);

        self::assertCount(3, self::lines($newest->getDisplay()));
        self::assertStringEndsWith(
            "no words today  %\n… more (--limit 0 for all)\n",
            self::timeless($newest->getDisplay()),
        );
        self::assertStringNotContainsString('more', $failed->getDisplay(), 'the only failed run');
        self::assertCount(4, self::lines($all->getDisplay()));
        self::assertStringNotContainsString('more', $asMany->getDisplay());
    }

    public function testTwentyAtMostUnlessAskedFor(): void
    {
        $traces = new Traces("$this->project/var/kept", Keep::Every);
        for ($run = 0; $run < 21; $run++) {
            $traces->run('Check', self::check(), new Word('fine'));
        }

        $tester = self::tester($this->project);
        $tester->run(['command' => 'runs']);

        self::assertCount(20, self::lines($tester->getDisplay()));
        self::assertStringEndsWith("… more (--limit 0 for all)\n", $tester->getDisplay());
    }

    public function testTheRunsInAFolderGivenInsteadOfTheProjects(): void
    {
        $ids = $this->keepRuns();

        $tester = self::tester(sys_get_temp_dir());
        $tester->run(['command' => 'runs', '--traces' => "$this->project/var/kept"]);

        self::assertSame(
            [
                "✗ {$ids['broke']}  Check  broke in Check the word: RuntimeException: no words today  %",
                "✓ {$ids['passed']}  Check  value \"fine\"  %",
            ],
            self::lines($tester->getDisplay()),
        );
    }

    public function testNoRunsKept(): void
    {
        $tester = self::tester($this->project);
        $tester->run(['command' => 'runs']);
        $failed = self::tester($this->project);
        $failed->run(['command' => 'runs', '--failed' => true]);

        $examples = self::tester($this->project);
        $examples->run(['command' => 'runs', '--examples' => true]);

        self::assertSame("No runs kept.\n", $tester->getDisplay());
        self::assertSame("No failed runs kept.\n", $failed->getDisplay());
        self::assertSame(
            "No example runs kept: TURNOUT_EXAMPLES=1 vendor/bin/behat keeps them in var/examples/.\n",
            $examples->getDisplay(),
        );
    }

    public function testOutsideAProjectTheFolderIsAskedFor(): void
    {
        foreach ([['command' => 'runs'], ['command' => 'run', 'id' => 'x']] as $input) {
            $tester = self::tester(sys_get_temp_dir());

            self::assertSame(1, $tester->run($input));
            self::assertStringContainsString('--traces <folder>', $tester->getDisplay());
        }
    }

    public function testARunByItsIdOrAPartOnlyItsIdHas(): void
    {
        $ids = $this->keepRuns();

        $whole = self::tester($this->project);
        $whole->run(['command' => 'run', 'id' => $ids['broke']]);
        $part = self::tester($this->project);
        $part->run(['command' => 'run', 'id' => substr($ids['broke'], -4)]);

        self::assertSame(0, $whole->getStatusCode());
        self::assertSame(
            [
                "✗ Check  Check  {$ids['broke']}  %",
                'in: Word(value: "ada")',
                '  ⚡ Check the word  %',
            ],
            array_slice(self::lines($whole->getDisplay()), 0, 3),
        );
        self::assertStringContainsString('RuntimeException: no words today', $whole->getDisplay());
        self::assertSame($whole->getDisplay(), $part->getDisplay());
    }

    public function testAnExampleRunWholeWithItsValues(): void
    {
        $ids = $this->keepRuns();

        $tester = self::tester($this->project);
        $tester->run(['command' => 'run', 'id' => $ids['example'], '--full' => true]);

        self::assertSame(
            [
                "✓ Check › A word [example]  Check  {$ids['example']}  %",
                'in: {"@":"Word","value":"example"}',
                '  ✓ Check the word  %',
                'value: "example"',
            ],
            self::lines($tester->getDisplay()),
        );
        self::assertStringEndsWith("\nvalue: \"example\"\n", $tester->getDisplay());
    }

    public function testARunNotThereSeveralOrNotARun(): void
    {
        $ids = $this->keepRuns();
        file_put_contents("$this->project/var/kept/check/20990101-000000-000000-zzzz.json", '{"format":"other"}');

        $missing = self::tester($this->project);
        $several = self::tester($this->project);
        $other = self::tester($this->project);

        self::assertSame(1, $missing->run(['command' => 'run', 'id' => 'nope']));
        self::assertSame(1, $several->run(['command' => 'run', 'id' => substr($ids['passed'], 0, 4)]));
        self::assertSame(1, self::tester($this->project)->run(['command' => 'run', 'id' => '']), 'no id, no run');
        self::assertSame(1, $other->run(['command' => 'run', 'id' => 'zzzz']));
        self::assertStringContainsString('No run kept with the id nope', $missing->getDisplay());
        self::assertStringContainsString(
            'Several runs have ' . substr($ids['passed'], 0, 4) . ' in their ids: '
            . implode(', ', [$ids['try'], $ids['example'], $ids['broke'], $ids['passed']]),
            (string) preg_replace('/\s+/', ' ', $several->getDisplay()),
        );
        self::assertStringContainsString('is not a run (turnout.trace/1)', $other->getDisplay());
    }

    public function testAProjectThatCannotBeBootedHasItsRunsInVarTraces(): void
    {
        file_put_contents("$this->project/config/services.php", '<?php throw new RuntimeException("broken");');
        $traces = new Traces("$this->project/var/traces", Keep::Every);
        $traces->run('Check', self::check(), new Word('ada'));

        $files = KeptRuns::ofProject($this->project)->files();

        self::assertCount(1, $files);
        self::assertStringStartsWith("$this->project/var/traces/check/", $files[0]['file']);
        self::assertSame('', $files[0]['kind']);
    }

    public function testAProjectWithoutTracesHasItsRunsInVarTraces(): void
    {
        file_put_contents("$this->project/config/services.php", '<?php return [];');
        mkdir("$this->project/var/traces/check", recursive: true);
        file_put_contents("$this->project/var/traces/check/20261215-120000-000000-ab12.json", '{}');

        self::assertSame(
            [[
                'file' => "$this->project/var/traces/check/20261215-120000-000000-ab12.json",
                'id' => '20261215-120000-000000-ab12',
                'kind' => '',
            ]],
            KeptRuns::ofProject($this->project)->files(),
        );
    }

    public function testTheExamplesAndTriesWithoutTheFolderOfRuns(): void
    {
        mkdir("$this->project/var/tries/1/check", recursive: true);
        file_put_contents("$this->project/var/tries/1/check/20261215-120000-000000-ab12.json", '{}');

        self::assertSame(
            ['try'],
            array_column(KeptRuns::ofProject($this->project)->files(), 'kind'),
            'var/kept is not there',
        );
    }

    public function testARunsPipelineDocumentBesideItsFolderInTheVersionItRanOn(): void
    {
        $ids = $this->keepRuns();
        $file = "$this->project/var/kept/check/{$ids['passed']}.json";
        $trace = KeptRuns::trace($file);
        self::assertNotNull($trace);

        $document = KeptRuns::pipelineOf($file, $trace);
        $other = KeptRuns::pipelineOf($file, ['version' => '000000000000'] + $trace);

        self::assertSame(['Check', $trace['version']], [$document['name'] ?? null, $document['version'] ?? null]);
        self::assertNull($other);
        self::assertNull(KeptRuns::trace("$this->project/nowhere.json"));
    }

    /**
     * Runs kept as the project would keep them: two by its `Traces` (one passed, one broke), an
     * example run, and a try, one after the other.
     *
     * @return array{passed: string, broke: string, example: string, try: string}
     */
    private function keepRuns(): array
    {
        $kept = new Traces("$this->project/var/kept", Keep::Every, values: true);
        $kept->run('Check', self::check(), new Word('fine'));
        try {
            $kept->run('Check', self::check(), new Word('ada'));
        } catch (RuntimeException) {
            // kept, then thrown on
        }
        new Traces("$this->project/var/examples", Keep::Every, values: true)
            ->run('Check', self::check(), new Word('example'), 'Check › A word');
        new Traces("$this->project/var/tries/1", Keep::Every, values: true)
            ->run('Check', self::check(), new Word('try'));

        $id = fn (string $folder, int $at): string => basename(
            (glob("$this->project/var/$folder/check/*.json") ?: [])[$at] ?? '',
            '.json',
        );

        return [
            'passed' => $id('kept', 0),
            'broke' => $id('kept', 1),
            'example' => $id('examples', 0),
            'try' => $id('tries/1', 0),
        ];
    }

    /** @return Pipeline<Word, string, BrokenPipe> */
    private static function check(): Pipeline
    {
        return Pipeline::for(Word::class, 'Check')->pipe(
            static fn (Word $word): string => $word->value === 'ada'
                ? throw new RuntimeException('no words today')
                : $word->value,
            'Check the word',
        );
    }

    /** The text written, each time (and what follows it on its line) as `%`. */
    private static function timeless(string $display): string
    {
        return (string) preg_replace('/  \d+\.\d\d ms.*$/mu', '  %', $display);
    }

    /**
     * The lines written, each with its time (and what follows it) as `%`.
     *
     * @return list<string>
     */
    private static function lines(string $display): array
    {
        return array_values(array_filter(
            array_map(
                static fn (string $line): string => (string) preg_replace('/  \d+\.\d\d ms.*$/u', '  %', $line),
                explode("\n", $display),
            ),
            static fn (string $line): bool => $line !== '' && !str_starts_with($line, '…'),
        ));
    }

    private static function tester(string $folder): ApplicationTester
    {
        $application = Console::application($folder, dirname(__DIR__, 2) . '/vendor/autoload.php');
        $application->setAutoExit(false);

        return new ApplicationTester($application);
    }
}
