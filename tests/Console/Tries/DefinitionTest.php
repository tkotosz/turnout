<?php

declare(strict_types=1);

namespace Turnout\Tests\Console\Tries;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Turnout\Console\Tools\Tries\Definition;
use Turnout\Viewer\Placeholder;
use Turnout\Viewer\StepArgument;
use Turnout\Viewer\StepKeyword;

final class DefinitionTest extends TestCase
{
    /** @return iterable<string, array{string, list<string|Placeholder>}> */
    public static function patterns(): iterable
    {
        yield 'Turnip' => [':name has visited :times times', [
            new Placeholder('name', true),
            ' has visited ',
            new Placeholder('times', true),
            ' times',
        ]];
        yield 'Turnip, text only' => ['nobody visits', ['nobody visits']];
        yield 'Turnip, nothing written' => ['', ['']];
        yield 'Turnip, optional words and alternatives in one form' => [
            'it is (the) visit/visits number :n\/2',
            ['it is the visit number ', new Placeholder('n', true), '/2'],
        ];
        yield 'a regex: its groups, numbered' => ['/^"([^"]*)" has (\d+) visits?$/', [
            '"',
            new Placeholder('1'),
            '" has ',
            new Placeholder('2'),
            ' visits',
        ]];
        yield 'a regex: named groups, numbered with the others' => [
            '#^(?P<name>\w+) and (?<other>\w+) and (\w+)$#i',
            [new Placeholder('name'), ' and ', new Placeholder('other'), ' and ', new Placeholder('3')],
        ];
        yield 'a regex: groups not captured, classes, counts, escapes' => [
            '/^(?:a|an) [Tt]ry\. \d{1,3} of (?=x)?(\w+)\s(?:(?:yes)|no)$/',
            ['a Try.  of ', new Placeholder('1'), ' yes'],
        ];
        yield 'a regex: a group inside a group' => [
            '/^((\w+) (\w+)) and (\w+)$/',
            [new Placeholder('1'), ' and ', new Placeholder('4')],
        ];
        yield 'a regex: groups inside groups, numbered as they open' => [
            '/^((?:a)(b)) (x(?<n>y)) (a(b(c))) (d)$/',
            [new Placeholder('1'), ' ', new Placeholder('3'), ' ', new Placeholder('5'), ' ', new Placeholder('8')],
        ];
        yield 'a regex: a group not captured, its groups numbered in every way of writing it' => [
            '/^(?:a(\d)|(b)) (c)$/',
            ['a', new Placeholder('1'), ' ', new Placeholder('3')],
        ];
        yield 'a regex: alternatives, the first' => ['/^one|two$/', ['one']];
        yield 'a regex: a class holding ] and ^' => ['/^[]x] [^a] (\d)$/', [']  ', new Placeholder('1')]];
        yield 'a regex: nothing but a group' => ['{^(.*)$}', [new Placeholder('1')]];
        yield 'a regex: nothing written' => ['/^$/', ['']];
    }

    /** @param list<string|Placeholder> $parts */
    #[DataProvider('patterns')]
    public function testSplitsAPatternIntoTextAndPlaceholders(string $pattern, array $parts): void
    {
        $definition = Definition::of('suite', StepKeyword::Given, $pattern, StepArgument::Table);

        self::assertEquals($parts, $definition->step->parts);
        self::assertSame([StepKeyword::Given, $pattern, StepArgument::Table], [
            $definition->step->keyword,
            $definition->step->pattern,
            $definition->step->argument,
        ]);
        self::assertSame('suite', $definition->suite);
    }

    /** @return iterable<string, array{string, string, ?list<string>}> */
    public static function lines(): iterable
    {
        yield 'Turnip: a word, a number' => [':name has visited :times times', 'ada has visited 2 times', ['ada', '2']];
        yield 'Turnip: quoted values, without their quotes' => [
            ':name has visited :times times',
            '"ada lovelace" has visited \'-1.5\' times',
            ['ada lovelace', '-1.5'],
        ];
        yield 'Turnip: any case' => [':name visits', 'ada VISITS', ['ada']];
        yield 'Turnip: an optional word left out, the other form' => [
            'it is (the) visit/visits number :n',
            'it is visits number 3',
            ['3'],
        ];
        yield 'Turnip: another line' => [':name visits', 'ada visits twice', null];
        yield 'Turnip: an escaped slash, a slash' => [':n\/:m visits', '3/2 visits', ['3', '2']];
        yield 'a regex: its groups in order, named or not' => [
            '/^(?P<name>\w+) has (\d+) visits?$/',
            'ada has 1 visit',
            ['ada', '1'],
        ];
        yield 'a regex: a group that matched nothing' => ['/^(a)?b$/', 'b', ['']];
        yield 'a regex: another line' => ['/^ada$/', 'grace', null];
        yield 'a regex that is no regex' => ['/^(ada$/', 'ada', null];
    }

    /** @param ?list<string> $values */
    #[DataProvider('lines')]
    public function testGivesEachPlaceholdersValueInALineItMatches(string $pattern, string $line, ?array $values): void
    {
        self::assertSame($values, Definition::of('suite', StepKeyword::When, $pattern, null)->values($line));
    }
}
