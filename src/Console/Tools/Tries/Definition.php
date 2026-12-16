<?php

declare(strict_types=1);

namespace Turnout\Console\Tools\Tries;

use Turnout\Viewer\Placeholder;
use Turnout\Viewer\StepArgument;
use Turnout\Viewer\StepDefinition;
use Turnout\Viewer\StepKeyword;

/**
 * A step definition as Behat lists it, with what a try needs of it: its pattern split into text
 * and placeholders (the viewer's `StepDefinition`), the suite defining it, and the regular
 * expression matching a scenario's line to it, giving each placeholder's value.
 *
 * Its pattern is a regex when Behat takes it for one (`/^…$/`, any delimiter Behat accepts), and a
 * Turnip pattern otherwise (`:name visits`), matched as Behat matches it.
 */
final readonly class Definition
{
    /** Behat's own test of a regex pattern (RegexPatternPolicy) */
    private const string REGEX = '/^(?:\{.*\}|([~\/#`]).*\1)[imsxADSUXJu]*$/s';

    /** what a Turnip placeholder matches: Behat's TurnipPatternPolicy::TOKEN_REGEX */
    private const string TOKEN = "[\"']?(?P<%s>(?<=\")[^\"]*(?=\")|(?<=')[^']*(?=')|\\-?[\\w\\.\\,]+)['\"]?";

    /**
     * @param list<int|string> $groups the match of each placeholder, in order: a group's name or
     *     number
     */
    private function __construct(
        public string $suite,
        public StepDefinition $step,
        private string $regex,
        private array $groups,
    ) {
    }

    /**
     * @param ?string $group the part of the tests defining it, for the viewer's picker (a context:
     *     `Compare users`)
     */
    public static function of(
        string $suite,
        StepKeyword $keyword,
        string $pattern,
        ?StepArgument $argument,
        ?string $group = null,
    ): self {
        return preg_match(self::REGEX, $pattern) === 1
            ? self::regex($suite, $keyword, $pattern, $argument, $group)
            : self::turnip($suite, $keyword, $pattern, $argument, $group);
    }

    /**
     * Each placeholder's value in a scenario's line (its text, without the keyword), in the order
     * of the placeholders; null when the line is not this step's.
     *
     * @return ?list<string>
     */
    public function values(string $text): ?array
    {
        if (@preg_match($this->regex, $text, $matches) !== 1) {
            return null;
        }

        return array_map(static fn (int|string $group): string => $matches[$group] ?? '', $this->groups);
    }

    private static function turnip(
        string $suite,
        StepKeyword $keyword,
        string $pattern,
        ?StepArgument $argument,
        ?string $group,
    ): self {
        $parts = [];
        $groups = [];
        foreach (preg_split('/:(\w+)/', $pattern, flags: PREG_SPLIT_DELIM_CAPTURE) ?: [] as $index => $piece) {
            if ($index % 2 === 1) {
                $parts[] = new Placeholder($piece, true);
                $groups[] = $piece;
            } elseif ($piece !== '') {
                // in one of its forms: `visit(s)` as `visits`, `visit/visits` as `visit`
                $parts[] = str_replace('\/', '/', (string) preg_replace(
                    ['/\(([^)]+)\)/', '/(\w+)\/\w+/'],
                    ['$1', '$1'],
                    $piece,
                ));
            }
        }

        // as Behat makes it (TurnipPatternPolicy::createTransformedRegex)
        $regex = (string) preg_replace(
            ['/\\\:(\w+)/', '/(\s)?\\\\\(([^\\\]+)\\\\\)(\s)?/', '/(\w+)\\\\\/(\w+)/'],
            [sprintf(self::TOKEN, '$1'), '(?:\1)?(?:\2)?(?:\3)?', '(?:\1|\2)'],
            preg_quote($pattern, '/'),
        );

        return new self(
            $suite,
            new StepDefinition($keyword, $pattern, $parts === [] ? [''] : $parts, $argument, $group),
            '/^' . str_replace('\\\/', '/', $regex) . '$/iu',
            $groups,
        );
    }

    private static function regex(
        string $suite,
        StepKeyword $keyword,
        string $pattern,
        ?StepArgument $argument,
        ?string $group,
    ): self {
        [$parts, $groups] = RegexPattern::read($pattern);

        return new self($suite, new StepDefinition($keyword, $pattern, $parts, $argument, $group), $pattern, $groups);
    }
}
