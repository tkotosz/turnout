<?php

declare(strict_types=1);

namespace Turnout\Tests\Console\Tries;

use PHPUnit\Framework\TestCase;
use Turnout\Console\Tools\Tries\FeatureFile;
use Turnout\Console\Tools\Tries\Features;
use Turnout\Console\Tools\Tries\Line;
use Turnout\Viewer\StepKeyword;

final class FeaturesTest extends TestCase
{
    private const string FEATURE = <<<'GHERKIN'
        # language: en
        @visits
        Feature: Visit
          In order to be counted
          As a visitor

          Background:
            Given grace has visited 1 time

          Scenario: Each visit is counted
            Given ada has visited 2 times
            And alan has visited 1 time
            When ada visits
            # a comment
            Then it is visit number 3
            But alan has 1 visit counted

          @tagged
          Scenario: Visits from a table
            Given these visits were counted:
              | name | times |
              | ada  | 2     |
            When ada visits

          Example: A note
            * "ada" visits, writing:
              """markdown
              Hello
                there
                 Given not a step
              ""quoted""
              """
            Then a note is kept:
              ```
              Bye
              ```

          Scenario Outline: A name is refused
            When <name> visits
            Then the visit is refused: "<name>"
            And these are kept:
              | <name> |

            Examples: short ones
              | name | why |
              | r2d2 | a \| digit |
            Scenarios:
              | name  | why  |
              | ada l | a space |

          Rule: Only for members

            Background:
              Given ada is a member

            Scenario: A member visits
              When ada visits
              Then it is visit number 1
              And these are kept:
                | ada |

          Scenario: Each visit is counted
            When the same title is used again

          Scenario Outline: A name is refused
            When the same title is used again for <name>

            Examples:
              | name | why        |
              | r2d2 | a \| digit |
        GHERKIN;

    public function testReadsEachScenarioWithItsBackgroundsSteps(): void
    {
        $scenarios = FeatureFile::scenarios(self::FEATURE);

        self::assertEquals(
            [
                new Line(StepKeyword::Given, 'grace has visited 1 time'),
                new Line(StepKeyword::Given, 'ada has visited 2 times'),
                new Line(StepKeyword::Given, 'alan has visited 1 time'),
                new Line(StepKeyword::When, 'ada visits'),
                new Line(StepKeyword::Then, 'it is visit number 3'),
                new Line(StepKeyword::Then, 'alan has 1 visit counted'),
            ],
            $scenarios['Visit › Each visit is counted'] ?? null,
            'an And and a But take the keyword before them; of two scenarios with a title, the first',
        );
        self::assertEquals(
            [
                new Line(StepKeyword::Given, 'grace has visited 1 time'),
                new Line(StepKeyword::Given, 'ada is a member'),
                new Line(StepKeyword::When, 'ada visits'),
                new Line(StepKeyword::Then, 'it is visit number 1'),
                new Line(StepKeyword::Then, 'these are kept:', '| ada |'),
            ],
            $scenarios['Visit › A member visits'] ?? null,
            'the feature\'s Background, then the rule\'s; a table after an outline\'s examples is its step\'s',
        );
    }

    public function testKeepsAStepsTableOrTextBlock(): void
    {
        $scenarios = FeatureFile::scenarios(self::FEATURE);

        self::assertEquals(
            new Line(StepKeyword::Given, 'these visits were counted:', "| name | times |\n| ada  | 2     |"),
            $scenarios['Visit › Visits from a table'][1] ?? null,
        );
        self::assertEquals(
            [
                new Line(
                    StepKeyword::Given,
                    '"ada" visits, writing:',
                    "Hello\n  there\n   Given not a step\n\"\"quoted\"\"",
                ),
                new Line(StepKeyword::Then, 'a note is kept:', 'Bye'),
            ],
            array_slice($scenarios['Visit › A note'] ?? [], 1),
            'its indentation taken off, as far as the delimiter\'s',
        );
    }

    public function testGivesEachRowOfAnOutlineItsValuesInPlace(): void
    {
        $scenarios = FeatureFile::scenarios(self::FEATURE);

        self::assertEquals(
            [
                new Line(StepKeyword::Given, 'grace has visited 1 time'),
                new Line(StepKeyword::When, 'r2d2 visits'),
                new Line(StepKeyword::Then, 'the visit is refused: "r2d2"'),
                new Line(StepKeyword::Then, 'these are kept:', '| r2d2 |'),
            ],
            $scenarios['Visit › A name is refused (name: "r2d2", why: "a | digit")'] ?? null,
        );
        self::assertSame(
            'ada l visits',
            ($scenarios['Visit › A name is refused (name: "ada l", why: "a space")'] ?? [])[1]->text ?? null,
            'every Examples table',
        );
        self::assertSame(
            $scenarios['Visit › A name is refused (name: "r2d2", why: "a | digit")'] ?? null,
            $scenarios['Visit › A name is refused'] ?? null,
            'the outline\'s title alone: its first row',
        );
        self::assertSame(
            [
                'Visit › Each visit is counted',
                'Visit › Visits from a table',
                'Visit › A note',
                'Visit › A name is refused (name: "r2d2", why: "a | digit")',
                'Visit › A name is refused',
                'Visit › A name is refused (name: "ada l", why: "a space")',
                'Visit › A member visits',
            ],
            array_keys($scenarios),
        );
    }

    public function testFindsAScenarioInFilesTheFirstOfTwoWithALabel(): void
    {
        $folder = sys_get_temp_dir() . '/turnout-features-' . bin2hex(random_bytes(4));
        mkdir($folder);
        file_put_contents("$folder/a.feature", "Feature: Visit\n  Scenario: Twice\n    When ada visits\n");
        file_put_contents("$folder/b.feature", "Feature: Visit\n  Scenario: Twice\n    When alan visits\n");

        $features = Features::read(["$folder/a.feature", "$folder/b.feature", "$folder/none.feature"]);
        array_map(unlink(...), glob("$folder/*") ?: []);
        rmdir($folder);

        self::assertEquals([new Line(StepKeyword::When, 'ada visits')], $features->scenario('Visit › Twice'));
        self::assertNull($features->scenario('Visit › Thrice'));
    }
}
