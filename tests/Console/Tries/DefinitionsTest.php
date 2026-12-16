<?php

declare(strict_types=1);

namespace Turnout\Tests\Console\Tries;

use PHPUnit\Framework\TestCase;
use Turnout\Console\Tools\Tries\Definition;
use Turnout\Console\Tools\Tries\Definitions;
use Turnout\Tests\Fixtures\Behat\VisitContext;
use Turnout\Viewer\StepArgument;
use Turnout\Viewer\StepKeyword;

final class DefinitionsTest extends TestCase
{
    private const string LISTING = <<<'TEXT'
        visits  | [Given|*] :name has visited :times times
                | at `App\VisitsContext::hasVisited()`

        visits  | [Given|*] /^these visits were counted:$/
                | Each row a name and how many times it visited.
                | at `App\VisitsContext::theseVisits()`

        visits  | [When|*] :name visits
                | at `App\VisitContext::visits()`

        members | [Given|*] :name has visited :times times
                | at `App\MemberContext::hasVisited()`

        members | [When|*] :name joins
                | at `App\MemberContext::joins()`

        TEXT;

    public function testReadsBehatsListingEachStepOnce(): void
    {
        $asked = [];
        $definitions = Definitions::parse(
            self::LISTING,
            static function (string $class, string $method) use (&$asked): ?StepArgument {
                $asked[] = "$class::$method";

                return $method === 'theseVisits' || "$class::$method" === 'App\MemberContext::hasVisited'
                    ? StepArgument::Table
                    : null;
            },
        );

        self::assertSame(
            ['visits', 'visits', 'visits', 'members', 'members'],
            array_map(static fn (Definition $definition): string => $definition->suite, $definitions->definitions),
        );
        $steps = $definitions->steps();
        self::assertSame(
            [
                'Given :name has visited :times times',
                'Given /^these visits were counted:$/',
                'When :name visits',
                'When :name joins',
            ],
            array_map(static fn ($step): string => "{$step->keyword->value} $step->pattern", $steps),
            'a step two suites define, once',
        );
        self::assertSame(
            [null, StepArgument::Table, null, null],
            array_column($steps, 'argument'),
            'the first of a step two suites define',
        );
        self::assertContains('App\VisitsContext::theseVisits', $asked);
    }

    public function testNamesAContextsGroupInWordsWithoutContextKeepingAcronyms(): void
    {
        self::assertSame('Compare users', Definitions::groupOf('App\\Tests\\CompareUsersContext'));
        self::assertSame('Users', Definitions::groupOf('UsersContext'));
        self::assertSame('Context', Definitions::groupOf('App\\Context'), 'a class named Context only');
        self::assertSame('Steps', Definitions::groupOf('Steps'), 'a class without Context at its end');
        self::assertSame('HTTP api', Definitions::groupOf('HTTPApiContext'));
        self::assertSame('Make a wish', Definitions::groupOf('MakeAWishContext'), 'one capital alone is a word');
        self::assertSame('Visit 2 times', Definitions::groupOf('Visit2TimesContext'));
    }

    public function testReadsWhatAStepTakesFromItsMethod(): void
    {
        $definitions = Definitions::parse(implode("\n", [
            'visits | [Given|*] /^these visits were counted:$/',
            '       | at `' . VisitContext::class . '::theseVisits()`',
            'visits | [When|*] /^"([^"]*)" visits, writing:$/',
            '       | at `' . VisitContext::class . '::visitsWriting()`',
            'visits | [When|*] :name visits',
            '       | at `' . VisitContext::class . '::visits()`',
            'visits | [When|*] :name leaves',
            '       | at `App\NoSuchContext::leaves()`',
            'visits | [Then|*] :name is gone',
            'visits | [Then|*] :name has rows',
            '       | at `' . Steps::class . '::tableOrText()`',
            'visits | [Then|*] :name has text',
            '       | at `' . Steps::class . '::otherTypesThenText()`',
        ]));

        self::assertSame(
            [StepArgument::Table, StepArgument::Text, null, null, null, StepArgument::Table, StepArgument::Text],
            array_column($definitions->steps(), 'argument'),
            'a table, a text block, nothing; nothing known of a class that is not there; a union, a nullable type',
        );
        self::assertSame(StepKeyword::Then, $definitions->steps()[4]->keyword);
    }

    public function testMatchesALineToItsDefinitionInASuiteOrAny(): void
    {
        $definitions = Definitions::parse(self::LISTING, static fn (): ?StepArgument => null);

        [$definition, $values] = $definitions->matching('ada has visited 2 times') ?? [null, []];
        $inMembers = $definitions->matching('ada has visited 2 times', 'members');

        self::assertSame(['visits', ':name has visited :times times', ['ada', '2']], [
            $definition?->suite,
            $definition?->step->pattern,
            $values,
        ]);
        self::assertSame('members', $inMembers[0]->suite ?? null);
        self::assertNull($definitions->matching('ada joins', 'visits'));
        self::assertNull($definitions->matching('ada dances'));
    }

    public function testRunsATryInTheFirstSuiteDefiningAllItsLines(): void
    {
        $definitions = Definitions::parse(self::LISTING, static fn (): ?StepArgument => null);

        self::assertSame('visits', $definitions->suiteFor(['ada has visited 2 times', 'ada visits']));
        self::assertSame('members', $definitions->suiteFor(['ada has visited 2 times', 'ada joins']));
        self::assertSame('visits', $definitions->suiteFor(['ada dances']), 'none: the first');
        self::assertNull(Definitions::parse('')->suiteFor(['ada visits']));
        self::assertSame(
            'first',
            Definitions::parse("first | [When|*] ada visits\nsecond | [When|*] ada joins")->suiteFor(['ada dances']),
        );
    }
}
