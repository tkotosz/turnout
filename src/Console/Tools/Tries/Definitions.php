<?php

declare(strict_types=1);

namespace Turnout\Console\Tools\Tries;

use Closure;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionType;
use ReflectionUnionType;
use Throwable;
use Turnout\Viewer\StepArgument;
use Turnout\Viewer\StepDefinition;
use Turnout\Viewer\StepKeyword;

/**
 * The step definitions of a project's Behat suites, as `behat --definitions i` lists them (each
 * its suite, keyword, pattern, and the method defining it), in that order. What a step takes on
 * the lines under it, a table or a text block, is read from that method's parameters: a
 * `TableNode` or a `PyStringNode`.
 */
final readonly class Definitions
{
    private const string HEAD = '/^(\S+)\s+\|\s\[(Given|When|Then)\|\*\]\s(.+)$/';
    private const string METHOD = '/^\s*\|\s+at\s+`([^`]+)::(\w+)\(\)`\s*$/';

    /** @param list<Definition> $definitions */
    private function __construct(public array $definitions)
    {
    }

    /**
     * The definitions in Behat's listing (`behat --definitions i --no-colors`).
     *
     * @param ?Closure(string, string): ?StepArgument $argumentOf what a class's method takes on
     *     the lines under its step; its parameters read by reflection when not given
     */
    public static function parse(string $listing, ?Closure $argumentOf = null): self
    {
        $argumentOf ??= self::argumentOf(...);
        $heads = [];
        $arguments = [];
        $groups = [];
        foreach (preg_split('/\R/', $listing) ?: [] as $line) {
            if (preg_match(self::HEAD, $line, $head) === 1) {
                $heads[] = [$head[1], StepKeyword::from($head[2]), $head[3]];
            } elseif ($heads !== [] && preg_match(self::METHOD, $line, $method) === 1) {
                $arguments[array_key_last($heads)] = $argumentOf($method[1], $method[2]);
                $groups[array_key_last($heads)] = self::groupOf($method[1]);
            }
        }
        $definitions = [];
        foreach ($heads as $index => [$suite, $keyword, $pattern]) {
            $definitions[] = Definition::of(
                $suite,
                $keyword,
                $pattern,
                $arguments[$index] ?? null,
                $groups[$index] ?? null,
            );
        }

        return new self($definitions);
    }

    /**
     * A context's name as the viewer's picker groups its steps under: its class's short name in
     * words, without `Context` (`App\Tests\CompareUsersContext`: `Compare users`).
     */
    public static function groupOf(string $class): string
    {
        $name = substr($class, (int) strrpos('\\' . $class, '\\'));
        $name = $name !== 'Context' && str_ends_with($name, 'Context') ? substr($name, 0, -7) : $name;
        // a space before each word: a capital after a small letter or a digit, the last capital of
        // an acronym before a word, a digit after a small letter
        $spaced = (string) preg_replace(
            '/(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])|(?<=[a-z])(?=[0-9])/',
            ' ',
            $name,
        );
        // an acronym (`HTTP`) kept as it is
        $words = array_map(
            static fn (string $word): string => strlen($word) > 1 && strtoupper($word) === $word
                ? $word
                : strtolower($word),
            explode(' ', $spaced),
        );

        return ucfirst(implode(' ', $words));
    }

    /**
     * The steps, each once (a context in two suites lists its steps twice; Behat tells steps apart
     * by their patterns, whatever their keywords).
     *
     * @return list<StepDefinition>
     */
    public function steps(): array
    {
        $steps = [];
        foreach ($this->definitions as $definition) {
            $steps[$definition->step->pattern] ??= $definition->step;
        }

        return array_values($steps);
    }

    /**
     * The definition a scenario's line runs, in a suite or any; null when none matches it.
     *
     * @return ?array{Definition, list<string>} the definition, and each placeholder's value
     */
    public function matching(string $text, ?string $suite = null): ?array
    {
        foreach ($this->definitions as $definition) {
            if ($suite !== null && $definition->suite !== $suite) {
                continue;
            }
            $values = $definition->values($text);
            if ($values !== null) {
                return [$definition, $values];
            }
        }

        return null;
    }

    /**
     * The suite to run a try's lines in: the first defining every line, else the first listed;
     * null when no suite defines any step.
     *
     * @param list<string> $texts the lines, without their keywords
     */
    public function suiteFor(array $texts): ?string
    {
        $suites = array_map(static fn (Definition $definition): string => $definition->suite, $this->definitions);
        foreach ($suites as $suite) {
            $defined = array_filter($texts, fn (string $text): bool => $this->matching($text, $suite) !== null);
            if (count($defined) === count($texts)) {
                return $suite;
            }
        }

        return $suites[0] ?? null;
    }

    /** A table or a text block, when the method takes one: a `TableNode` or a `PyStringNode`. */
    private static function argumentOf(string $class, string $method): ?StepArgument
    {
        try {
            $parameters = new ReflectionMethod($class, $method)->getParameters();
        } catch (Throwable) {
            // a class that can't be loaded: no argument known
            return null;
        }
        foreach ($parameters as $parameter) {
            foreach (self::typeNames($parameter->getType()) as $type) {
                $argument = match ($type) {
                    'Behat\Gherkin\Node\TableNode' => StepArgument::Table,
                    'Behat\Gherkin\Node\PyStringNode' => StepArgument::Text,
                    default => null,
                };
                if ($argument !== null) {
                    return $argument;
                }
            }
        }

        return null;
    }

    /** @return list<string> */
    private static function typeNames(?ReflectionType $type): array
    {
        if ($type instanceof ReflectionNamedType) {
            return [$type->getName()];
        }
        if ($type instanceof ReflectionUnionType) {
            return array_merge(...array_map(self::typeNames(...), $type->getTypes()));
        }

        // none, or an intersection: neither is a table or a text block
        return [];
    }
}
