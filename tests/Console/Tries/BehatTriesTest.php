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
use Turnout\Viewer\StepOutcome;

/** Tries run by the real Behat, on a copy of a project with a tiny suite (TriedProject). */
final class BehatTriesTest extends TestCase
{
    private const string FAKE = __DIR__ . '/../../Fixtures/Behat/fake-behat.php';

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

    public function testListsTheStepsTheSuiteDefinesWithTheirPlaceholdersArgumentsAndGroups(): void
    {
        $steps = new BehatTries($this->root)->steps();

        self::assertEquals(
            [
                new StepDefinition(StepKeyword::Given, ':name has visited :times time(s)', [
                    new Placeholder('name', true),
                    ' has visited ',
                    new Placeholder('times', true),
                    ' times',
                ], group: 'Visit'),
                new StepDefinition(
                    StepKeyword::Given,
                    '/^these visits were counted:$/',
                    ['these visits were counted:'],
                    StepArgument::Table,
                    'Visit',
                ),
                new StepDefinition(
                    StepKeyword::When,
                    ':name visits',
                    [new Placeholder('name', true), ' visits'],
                    group: 'Visit',
                ),
                new StepDefinition(
                    StepKeyword::When,
                    '/^"([^"]*)" visits, writing:$/',
                    ['"', new Placeholder('1'), '" visits, writing:'],
                    StepArgument::Text,
                    'Visit',
                ),
                new StepDefinition(
                    StepKeyword::Then,
                    'it is visit/visits number :number',
                    ['it is visit number ', new Placeholder('number', true)],
                    group: 'Visit',
                ),
                new StepDefinition(
                    StepKeyword::Then,
                    '/^(?P<name>[\w ]+) has (\d+) visits? counted$/',
                    [new Placeholder('name'), ' has ', new Placeholder('2'), ' visits counted'],
                    group: 'Visit',
                ),
                new StepDefinition(
                    StepKeyword::When,
                    ':name joins',
                    [new Placeholder('name', true), ' joins'],
                    group: 'Member',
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
        self::assertStringContainsString('Then it is visit number 3', $result->output, 'Behat\'s pretty output');
        self::assertStringNotContainsString("\e[", $result->output, 'no colors');
        self::assertSame(array_fill(0, 3, StepOutcome::Passed), $result->steps, 'each step\'s outcome');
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
        self::assertSame([StepOutcome::Passed, StepOutcome::Failed], $result->steps);
        self::assertCount(2, $result->documents, 'its run kept as it ran');
    }

    public function testATryOfAStepNoOneDefinesFails(): void
    {
        $result = new BehatTries($this->root)->run("When ada dances");

        self::assertFalse($result->passed);
        self::assertStringContainsString('1 undefined', $result->output);
        self::assertSame([StepOutcome::Undefined], $result->steps);
        self::assertSame([], $result->documents);
    }

    public function testRefusesWhatIsNotAScenariosSteps(): void
    {
        $tries = new BehatTries($this->root);

        $scenario = $tries->run("Scenario: Mine\nWhen ada visits");
        $none = $tries->run("\n  # nothing\n");
        $inText = $tries->run("When \"ada\" visits, writing:\n\"\"\"\nScenario: a line of the text\n\"\"\"");
        $afterText = $tries->run("When \"ada\" visits, writing:\n```\n\"\"\"\n```\nExamples:");

        self::assertFalse($scenario->passed);
        self::assertSame(
            "A try is the steps of one scenario, without this line: Scenario: Mine\n",
            $scenario->output,
        );
        self::assertFalse($none->passed);
        self::assertSame("No steps: a try is a scenario's Given, When and Then lines.\n", $none->output);
        self::assertTrue($inText->passed, 'a text block holds any line');
        self::assertSame("A try is the steps of one scenario, without this line: Examples:\n", $afterText->output);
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

    public function testRunsBehatInTheProjectWithItsEnvironmentKeepingBothOutputs(): void
    {
        putenv('TURNOUT_FAKE_INHERITED=yes');
        putenv('BEHAT_PARAMS={"formatters":{"progress":true}}');
        try {
            $result = new BehatTries($this->root, self::FAKE)->run('When ada visits');
        } finally {
            putenv('TURNOUT_FAKE_INHERITED');
            putenv('BEHAT_PARAMS');
        }
        $id = basename((glob("$this->root/var/tries/*", GLOB_ONLYDIR) ?: [''])[0]);

        self::assertTrue($result->passed);
        self::assertSame(
            'arguments: --no-colors --no-interaction --no-snippets --strict --format=pretty --out=std '
                . "--format=progress --out=var/tries/$id/progress.txt var/tries/$id/try.feature\n"
                . "TURNOUT_EXAMPLES: var/tries/$id\n"
                . 'BEHAT_PARAMS: {"formatters":{"progress":true},"suites":{"visits":{"paths":["'
                . str_replace('/', '\/', "$this->root/var/tries/$id") . "\"]}}}\n"
                . "inherited: yes\n"
                . "on the error output\n",
            $result->output,
        );
    }

    public function testStopsBehatWhenItRunsTooLong(): void
    {
        putenv('TURNOUT_FAKE_SLEEP=1');
        try {
            $result = new BehatTries($this->root, self::FAKE, seconds: 1)->run('When ada visits');
        } finally {
            putenv('TURNOUT_FAKE_SLEEP');
        }

        self::assertFalse($result->passed);
        self::assertStringStartsWith('arguments: ', $result->output, 'what it said before');
        self::assertStringEndsWith("\nStopped: Behat ran longer than 1 seconds.\n", $result->output);
    }

    public function testRunsATryInTheSuiteDefiningItsSteps(): void
    {
        $result = new BehatTries($this->root)->run('When ada joins');

        self::assertTrue($result->passed, $result->output);
        self::assertStringContainsString('MemberContext::joins()', $result->output);
    }

    public function testSaysWhenTheSuiteSetsItsOwnPaths(): void
    {
        $config = (string) file_get_contents("$this->root/behat.php");
        file_put_contents(
            "$this->root/behat.php",
            str_replace("'autowire' => true,", "'autowire' => true, 'paths' => ['%paths.base%/features'],", $config),
        );

        $result = new BehatTries($this->root)->run('When ada visits');

        self::assertFalse($result->passed);
        self::assertStringContainsString('No specifications found', $result->output, 'Behat\'s output, and why');
        self::assertStringEndsWith(
            "\nA try runs in the suite \"visits\", its paths set to the try's folder: "
                . "behat.php setting the suite's own paths keeps it from running there.\n",
            $result->output,
        );
    }

    public function testWritesTheStepsAsGivenIndentedUnderTheScenario(): void
    {
        new BehatTries($this->root, self::FAKE)->run("\n  When ada visits   \n   \n  ```\n  text\n  ```\n");
        $file = (glob("$this->root/var/tries/*/try.feature") ?: [''])[0];

        self::assertStringEndsWith(
            "Scenario: Try " . basename(dirname($file)) . "\n"
                . "      When ada visits\n\n      ```\n      text\n      ```\n",
            (string) file_get_contents($file),
        );
    }

    public function testFindsAScenarioWithALineNoStepDefines(): void
    {
        $tries = new BehatTries($this->root);
        $tries->run("Given ada has visited 2 times\nWhen ada dances");
        $id = basename((glob("$this->root/var/tries/*", GLOB_ONLYDIR) ?: [''])[0]);

        $scenario = $tries->scenario("Tries › Try $id");

        self::assertEquals(new ScenarioStep(StepKeyword::When, 'ada dances', null), $scenario[1] ?? null);
    }

    public function testFindsAScenarioInTheFeatureFilesInTheirOrder(): void
    {
        mkdir("$this->root/features/more");
        file_put_contents(
            "$this->root/features/more/visit.feature",
            "Feature: Visit\n  Scenario: Each visit is counted\n    When alan visits\n",
        );
        file_put_contents("$this->root/features/notes.txt", "Feature: Visit\n");

        $scenario = new BehatTries($this->root)->scenario('Visit › Each visit is counted');

        self::assertSame('alan visits', $scenario[0]->text ?? null, 'features/more/ before features/visit.feature');
    }

    public function testIsOfferedInAProjectWithBehatOutsideProduction(): void
    {
        $production = TriedProject::make('prod');
        $offeredInProduction = BehatTries::offered($production);
        TriedProject::remove($production);
        $offered = BehatTries::offered($this->root);
        rename("$this->root/behat.php", "$this->root/behat.dist.php");
        $withDist = BehatTries::offered($this->root);
        unlink("$this->root/behat.dist.php");
        $withoutConfiguration = BehatTries::offered($this->root);
        unlink("$this->root/vendor/bin/behat");
        $withoutBehat = BehatTries::offered($this->root);

        self::assertTrue($offered);
        self::assertTrue($withDist, 'behat.dist.php');
        self::assertFalse($withoutConfiguration);
        self::assertFalse($offeredInProduction);
        self::assertFalse($withoutBehat);
        self::assertFalse(BehatTries::offered(__DIR__), 'no behat.php');
    }

    public function testReadsEachStepsOutcomeFromBehatsProgressFormat(): void
    {
        $file = "$this->root/progress.txt";
        file_put_contents($file, str_repeat('.', 70) . " 70\n.F-UP\n\n--- Failed steps:\n\n    Then 1. F\n");

        self::assertSame(
            [
                ...array_fill(0, 71, StepOutcome::Passed),
                StepOutcome::Failed,
                StepOutcome::Skipped,
                StepOutcome::Undefined,
                StepOutcome::Pending,
            ],
            BehatTries::outcomes($file),
            'a line of 70 and its count, then the rest; the summary after the empty line not read',
        );
        self::assertSame([], BehatTries::outcomes("$this->root/none.txt"));
    }
}
