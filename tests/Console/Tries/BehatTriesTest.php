<?php

declare(strict_types=1);

namespace Turnout\Tests\Console\Tries;

use PHPUnit\Framework\TestCase;
use stdClass;
use Turnout\Console\Tools\Tries\BehatTries;
use Turnout\Viewer\Document;
use Turnout\Viewer\Placeholder;
use Turnout\Viewer\ScenarioStep;
use Turnout\Viewer\StepArgument;
use Turnout\Viewer\StepDefinition;
use Turnout\Viewer\StepKeyword;

/** Tries run by the real Behat, on a copy of a project with a tiny suite (TriedProject). */
final class BehatTriesTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = TriedProject::make();
    }

    protected function tearDown(): void
    {
        TriedProject::remove($this->root);
        // what reading the projects' .env put (BehatTries::offered), taken back for the next tests
        foreach (['APP_ENV', 'SYMFONY_DOTENV_VARS', 'SYMFONY_DOTENV_PATH'] as $name) {
            unset($_ENV[$name], $_SERVER[$name]);
        }
    }

    public function testListsTheStepsTheSuiteDefinesWithTheirPlaceholdersAndArguments(): void
    {
        $steps = new BehatTries($this->root)->steps();

        self::assertEquals(
            [
                new StepDefinition(StepKeyword::Given, ':name has visited :times time(s)', [
                    new Placeholder('name', true),
                    ' has visited ',
                    new Placeholder('times', true),
                    ' times',
                ]),
                new StepDefinition(
                    StepKeyword::Given,
                    '/^these visits were counted:$/',
                    ['these visits were counted:'],
                    StepArgument::Table,
                ),
                new StepDefinition(StepKeyword::When, ':name visits', [new Placeholder('name', true), ' visits']),
                new StepDefinition(
                    StepKeyword::When,
                    '/^"([^"]*)" visits, writing:$/',
                    ['"', new Placeholder('1'), '" visits, writing:'],
                    StepArgument::Text,
                ),
                new StepDefinition(
                    StepKeyword::Then,
                    'it is visit/visits number :number',
                    ['it is visit number ', new Placeholder('number', true)],
                ),
                new StepDefinition(
                    StepKeyword::Then,
                    '/^(?P<name>[\w ]+) has (\d+) visits? counted$/',
                    [new Placeholder('name'), ' has ', new Placeholder('2'), ' visits counted'],
                ),
            ],
            $steps,
        );
    }

    public function testFindsAScenarioByItsLabelEachLineMatchedToItsStepWithItsValues(): void
    {
        $tries = new BehatTries($this->root);
        $steps = $tries->steps();

        $scenario = $tries->scenario('Visit › A visit with a note');

        self::assertEquals(
            [
                new ScenarioStep(StepKeyword::Given, 'grace has visited 1 time', $steps[0], ['grace', '1']),
                new ScenarioStep(
                    StepKeyword::When,
                    '"ada lovelace" visits, writing:',
                    $steps[3],
                    ['ada lovelace'],
                    "Hello\n  there",
                ),
                new ScenarioStep(
                    StepKeyword::Then,
                    'ada lovelace has 1 visit counted',
                    $steps[5],
                    ['ada lovelace', '1'],
                ),
            ],
            $scenario,
            'the Background first; a regex group\'s value as it is written',
        );
        self::assertNull($tries->scenario('Visit › No such scenario'));
    }

    public function testFindsAnOutlinesRowWithItsValuesInPlace(): void
    {
        $scenario = new BehatTries($this->root)
            ->scenario('Visit › The first visit is number 1 (name: "grace", number: "2")');

        self::assertNotNull($scenario);
        self::assertSame(
            ['grace has visited 1 time', 'grace visits', 'it is visit number 2'],
            array_map(static fn (ScenarioStep $step): string => $step->text, $scenario),
        );
        self::assertSame([['grace', '1'], ['grace'], ['2']], array_column($scenario, 'values'));
    }

    public function testRunsATryAsAScenarioOfItsOwnKeepingItsRuns(): void
    {
        $result = new BehatTries($this->root)->run(
            "Given ada has visited 2 times\nWhen ada visits\nThen it is visit number 3\n",
        );

        self::assertTrue($result->passed, $result->output);
        self::assertStringContainsString('1 scenario (1 passed)', $result->output);
        self::assertStringNotContainsString("\e[", $result->output, 'no colors');
        $tries = glob("$this->root/var/tries/*", GLOB_ONLYDIR) ?: [];
        self::assertCount(1, $tries);
        $id = basename($tries[0]);
        self::assertMatchesRegularExpression('/^\d{8}-\d{6}-\d{6}-[0-9a-f]{4}$/', $id);
        self::assertSame(
            "Feature: Tries\n"
                . "  Steps put together in the viewer (turnout view), run as the application tests run.\n\n"
                . "  Scenario: Try $id\n"
                . "    Given ada has visited 2 times\n    When ada visits\n    Then it is visit number 3\n",
            file_get_contents("$tries[0]/try.feature"),
        );
        self::assertSame($result->output, file_get_contents("$tries[0]/output.txt"), 'Behat\'s output kept beside');
        $runs = array_values(array_filter(
            $result->documents,
            static fn (Document $document): bool => $document->data instanceof stdClass
                && ($document->data->format ?? null) === 'turnout.trace/1',
        ));
        self::assertCount(1, $runs, 'the When\'s run, kept in the try\'s folder (TURNOUT_EXAMPLES)');
        self::assertInstanceOf(stdClass::class, $runs[0]->data);
        self::assertSame("Tries › Try $id", $runs[0]->data->label ?? null);
        self::assertStringStartsWith("$tries[0]/", $runs[0]->file);
        self::assertCount(2, $result->documents, 'and the pipeline it ran on');
    }

    public function testATryOfAStepWithATableOrATextBlockPasses(): void
    {
        $tries = new BehatTries($this->root);

        $table = $tries->run(
            "Given these visits were counted:\n  | name | times |\n  | ada  | 2     |\n"
                . "When ada visits\nThen it is visit number 3",
        );
        $text = $tries->run("When \"ada\" visits, writing:\n  \"\"\"\n  Hello\n  \"\"\"\nThen ada has 1 visit counted");

        self::assertTrue($table->passed, $table->output);
        self::assertTrue($text->passed, $text->output);
    }

    public function testAFailingTryFailsWithBehatsOutputAndKeepsItsRuns(): void
    {
        $result = new BehatTries($this->root)->run("When ada visits\nThen it is visit number 7");

        self::assertFalse($result->passed);
        self::assertStringContainsString('it is visit number 1', $result->output);
        self::assertStringContainsString('1 scenario (1 failed)', $result->output);
        self::assertCount(2, $result->documents, 'its run kept as it ran');
    }

    public function testATryOfAStepNoOneDefinesFails(): void
    {
        $result = new BehatTries($this->root)->run("When ada dances");

        self::assertFalse($result->passed);
        self::assertStringContainsString('1 undefined', $result->output);
        self::assertSame([], $result->documents);
    }

    public function testRefusesWhatIsNotAScenariosSteps(): void
    {
        $tries = new BehatTries($this->root);

        $scenario = $tries->run("Scenario: Mine\nWhen ada visits");
        $none = $tries->run("\n  # nothing\n");
        $inText = $tries->run("When \"ada\" visits, writing:\n\"\"\"\nScenario: a line of the text\n\"\"\"");

        self::assertFalse($scenario->passed);
        self::assertSame(
            "A try is the steps of one scenario, without this line: Scenario: Mine\n",
            $scenario->output,
        );
        self::assertFalse($none->passed);
        self::assertSame("No steps: a try is a scenario's Given, When and Then lines.\n", $none->output);
        self::assertTrue($inText->passed, 'a text block holds any line');
        self::assertCount(1, glob("$this->root/var/tries/*", GLOB_ONLYDIR) ?: [], 'nothing written for one refused');
    }

    public function testKeepsTheNewestTriesOnly(): void
    {
        $tries = new BehatTries($this->root, kept: 2);
        mkdir("$this->root/var/tries/not-a-try", 0777, true);

        $tries->run("When ada visits\nThen it is visit number 1");
        $tries->run("When ada visits\nThen it is visit number 1");
        $tries->run("When ada visits\nThen it is visit number 1");

        $kept = array_map(basename(...), glob("$this->root/var/tries/*", GLOB_ONLYDIR) ?: []);
        self::assertCount(3, $kept);
        self::assertContains('not-a-try', $kept, 'a folder not a try\'s is left alone');
    }

    public function testTriesAgainFromATrysOwnSteps(): void
    {
        $tries = new BehatTries($this->root);
        $tries->run("Given ada has visited 2 times\nWhen ada visits");
        $id = basename((glob("$this->root/var/tries/*", GLOB_ONLYDIR) ?: [''])[0]);

        $scenario = $tries->scenario("Tries › Try $id");

        self::assertNotNull($scenario);
        self::assertSame(['ada has visited 2 times', 'ada visits'], array_column($scenario, 'text'));
    }

    public function testStopsBehatWhenItRunsTooLong(): void
    {
        // lists its steps at once, but never ends a run
        file_put_contents(
            "$this->root/vendor/bin/slow",
            "<?php\n\nif (in_array('--definitions', \$argv, true)) {\n"
                . "    echo \"visits | [When|*] :name visits\\n\";\n    exit(0);\n}\nsleep(5);\n",
        );

        $result = new BehatTries($this->root, "$this->root/vendor/bin/slow", seconds: 1)->run('When ada visits');

        self::assertFalse($result->passed);
        self::assertStringContainsString('Stopped: Behat ran longer than 1 seconds.', $result->output);
    }

    public function testIsOfferedInAProjectWithBehatOutsideProduction(): void
    {
        $production = TriedProject::make('prod');
        $offeredInProduction = BehatTries::offered($production);
        TriedProject::remove($production);
        $offered = BehatTries::offered($this->root);
        unlink("$this->root/vendor/bin/behat");
        $withoutBehat = BehatTries::offered($this->root);

        self::assertTrue($offered);
        self::assertFalse($offeredInProduction);
        self::assertFalse($withoutBehat);
        self::assertFalse(BehatTries::offered(__DIR__), 'no behat.php');
    }
}
