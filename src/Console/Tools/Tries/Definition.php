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

    /** a group that captures: not `(?:`, `(?=`, …, unless named (`(?P<name>`, `(?<name>`, `(?'name'`) */
    private const string CAPTURING = '/\G\((?!\?)|\G\(\?(?:P?<[A-Za-z_]|\'[A-Za-z_])/';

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

    public static function of(string $suite, StepKeyword $keyword, string $pattern, ?StepArgument $argument): self
    {
        return preg_match(self::REGEX, $pattern) === 1
            ? self::regex($suite, $keyword, $pattern, $argument)
            : self::turnip($suite, $keyword, $pattern, $argument);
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

    private static function turnip(string $suite, StepKeyword $keyword, string $pattern, ?StepArgument $argument): self
    {
        $pieces = preg_split('/:(\w+)/', $pattern, flags: PREG_SPLIT_DELIM_CAPTURE) ?: [$pattern];
        $parts = [];
        $groups = [];
        foreach ($pieces as $index => $piece) {
            if ($index % 2 === 1) {
                $parts[] = new Placeholder($piece, true);
                $groups[] = $piece;
            } elseif ($piece !== '') {
                $parts[] = self::oneForm($piece);
            }
        }

        // as Behat makes it (TurnipPatternPolicy::createTransformedRegex)
        $regex = preg_quote($pattern, '/');
        $regex = (string) preg_replace_callback(
            '/\\\:(\w+)/',
            static fn (array $token): string => sprintf(self::TOKEN, $token[1]),
            $regex,
        );
        $regex = (string) preg_replace('/(\s)?\\\\\(([^\\\]+)\\\\\)(\s)?/', '(?:\1)?(?:\2)?(?:\3)?', $regex);
        $regex = (string) preg_replace('/(\w+)\\\\\/(\w+)/', '(?:\1|\2)', $regex);
        $regex = str_replace('\\\/', '/', $regex);

        return new self(
            $suite,
            new StepDefinition($keyword, $pattern, $parts === [] ? [''] : $parts, $argument),
            "/^$regex\$/iu",
            $groups,
        );
    }

    /** A Turnip pattern's text in one of its forms: `visit(s)` as `visits`, `visit/visits` as `visit`. */
    private static function oneForm(string $text): string
    {
        $text = (string) preg_replace('/\(([^)]+)\)/', '$1', $text);
        $text = (string) preg_replace('/(\w+)\/\w+/', '$1', $text);

        return str_replace('\\/', '/', $text);
    }

    private static function regex(string $suite, StepKeyword $keyword, string $pattern, ?StepArgument $argument): self
    {
        $body = self::body($pattern);
        $parts = [];
        $groups = [];
        $text = '';
        $number = 0;
        $length = strlen($body);
        for ($at = 0; $at < $length; $at++) {
            $char = $body[$at];
            if ($char === '|') {
                // another way of writing the line: the first is enough
                break;
            }
            if ($char === '\\' && $at + 1 < $length) {
                $at++;
                $text .= match ($body[$at]) {
                    's' => ' ',
                    default => ctype_alnum($body[$at]) ? '' : $body[$at],
                };
            } elseif ($char === '[') {
                // a class: its first character stands for it
                $end = self::classEnd($body, $at);
                $first = substr($body, $at + 1, 1);
                $text .= $first === '^' || $first === '\\' ? '' : $first;
                $at = $end;
            } elseif (in_array($char, ['?', '*', '+'], true)) {
                // the character before stays: one of the forms the line takes
                continue;
            } elseif ($char === '{' && preg_match('/\G\{\d*,?\d*\}/', $body, $count, 0, $at) === 1) {
                $at += strlen($count[0]) - 1;
            } elseif (($char === '^' && $at === 0) || ($char === '$' && $at === $length - 1)) {
                continue;
            } elseif ($char === '(') {
                $end = self::groupEnd($body, $at);
                $inside = substr($body, $at + 1, $end - $at - 1);
                $name = preg_match('/^\?(?:P?<([A-Za-z_]\w*)>|\'([A-Za-z_]\w*)\')/', $inside, $named) === 1
                    ? implode('', array_slice($named, 1))
                    : null;
                if ($name !== null || !str_starts_with($inside, '?')) {
                    $number++;
                    if ($text !== '') {
                        $parts[] = $text;
                        $text = '';
                    }
                    $parts[] = new Placeholder($name ?? (string) $number, false);
                    $groups[] = $name ?? $number;
                } elseif (str_starts_with($inside, '?:')) {
                    // a group not captured: read on in its first way of writing it
                    $body = substr($body, 0, $at) . self::firstWay(substr($inside, 2)) . substr($body, $end + 1);
                    $length = strlen($body);
                    $at--;

                    continue;
                }
                // the groups inside it are numbered too
                $number += self::capturing($inside);
                $at = $end;
            } else {
                $text .= $char;
            }
        }
        if ($text !== '') {
            $parts[] = $text;
        }

        return new self(
            $suite,
            new StepDefinition($keyword, $pattern, $parts === [] ? [''] : $parts, $argument),
            $pattern,
            $groups,
        );
    }

    /** A regex's pattern, without its delimiters and flags. */
    private static function body(string $pattern): string
    {
        $closing = $pattern[0] === '{' ? '}' : $pattern[0];

        return substr($pattern, 1, (int) strrpos($pattern, $closing) - 1);
    }

    /** A group's first way of writing it: up to its first `|` outside the groups and classes inside it. */
    private static function firstWay(string $inside): string
    {
        $length = strlen($inside);
        $depth = 0;
        for ($at = 0; $at < $length; $at++) {
            $char = $inside[$at];
            if ($char === '\\') {
                $at++;
            } elseif ($char === '[') {
                $at = self::classEnd($inside, $at);
            } elseif ($char === '(') {
                $depth++;
            } elseif ($char === ')') {
                $depth--;
            } elseif ($char === '|' && $depth === 0) {
                return substr($inside, 0, $at);
            }
        }

        return $inside;
    }

    /** How many groups capture inside a group's text. */
    private static function capturing(string $inside): int
    {
        $count = 0;
        $length = strlen($inside);
        for ($at = 0; $at < $length; $at++) {
            if ($inside[$at] === '\\') {
                $at++;
            } elseif ($inside[$at] === '[') {
                $at = self::classEnd($inside, $at);
            } elseif ($inside[$at] === '(' && preg_match(self::CAPTURING, $inside, $group, 0, $at) === 1) {
                $count++;
            }
        }

        return $count;
    }

    /** Where a character class ends: its `]`. */
    private static function classEnd(string $body, int $at): int
    {
        $length = strlen($body);
        $at += substr($body, $at + 1, 1) === '^' ? 2 : 1;
        // a `]` first in the class is one of its characters
        $at += substr($body, $at, 1) === ']' ? 1 : 0;
        for (; $at < $length; $at++) {
            if ($body[$at] === '\\') {
                $at++;
            } elseif ($body[$at] === ']') {
                return $at;
            }
        }

        return $length - 1;
    }

    /** Where a group ends: its `)`. */
    private static function groupEnd(string $body, int $at): int
    {
        $depth = 0;
        $length = strlen($body);
        for (; $at < $length; $at++) {
            $char = $body[$at];
            if ($char === '\\') {
                $at++;
            } elseif ($char === '[') {
                $at = self::classEnd($body, $at);
            } elseif ($char === '(') {
                $depth++;
            } elseif ($char === ')' && --$depth === 0) {
                return $at;
            }
        }

        return $length - 1;
    }
}
