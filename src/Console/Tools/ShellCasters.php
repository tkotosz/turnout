<?php

declare(strict_types=1);

namespace Turnout\Console\Tools;

use Closure;
use ReflectionClass;
use ReflectionException;
use ReflectionMethod;
use Symfony\Component\VarDumper\Caster\Caster;
use Symfony\Component\VarDumper\Cloner\Stub;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Description\StepDescription;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\Invalid;
use Turnout\Pipeline\Pipeline;

/**
 * How `turnout shell` shows Turnout's values (casters of Symfony's VarDumper, which PsySH shows
 * values with): a domain error marked as the error rail's (`✗ InvalidName { name: "r2d2" }`); a
 * `BrokenPipe` as the stage that threw, where it is written, and the exception (`⚡`); a
 * `Pipeline` as its stages, as `describe()` gives them, not its closures; `Invalid` as its errors
 * by part. Any other value as PsySH shows it: an object by its fields.
 */
final readonly class ShellCasters
{
    /** @param string $root the project's folder, its real path: files are given relative to it */
    public function __construct(private string $root)
    {
    }

    /**
     * Each caster takes the arguments it uses, of those var-dumper gives (the object, its fields,
     * its stub, whether it is nested): PHP leaves the others out.
     *
     * @return array<class-string, Closure(object, array<mixed>, Stub, bool): array<mixed>> each class → its caster
     */
    public function casters(): array
    {
        return [
            DomainError::class => self::domainError(...),
            BrokenPipe::class => $this->brokenPipe(...),
            Pipeline::class => self::pipeline(...),
            Invalid::class => self::invalid(...),
        ];
    }

    /**
     * @param array<mixed> $fields
     * @return array<mixed>
     */
    private static function domainError(object $error, array $fields, Stub $stub): array
    {
        $stub->class = '✗ ' . get_debug_type($error);

        return $fields;
    }

    /**
     * @param array<mixed> $fields
     * @return array<mixed>
     */
    private function brokenPipe(object $pipe, array $fields, Stub $stub): array
    {
        if (!$pipe instanceof BrokenPipe) {
            return $fields;
        }
        $stub->class = '⚡ ' . BrokenPipe::class;
        $at = $this->writtenAt($pipe->step);

        return [
            Caster::PREFIX_VIRTUAL . 'stage' => $pipe->name ?? $pipe->step,
            ...($at === null ? [] : [Caster::PREFIX_VIRTUAL . 'at' => $at]),
            Caster::PREFIX_VIRTUAL . 'exception' => $pipe->exception,
            ...($pipe->hint === null ? [] : [Caster::PREFIX_VIRTUAL . 'hint' => $pipe->hint]),
        ];
    }

    /**
     * @param array<mixed> $fields
     * @return array<mixed>
     */
    private static function pipeline(object $pipeline, array $fields): array
    {
        if (!$pipeline instanceof Pipeline) {
            return $fields;
        }
        $described = $pipeline->describe();

        return [
            Caster::PREFIX_VIRTUAL . 'name' => $described->name,
            Caster::PREFIX_VIRTUAL . 'input' => self::shortTypes($described->inputType),
            Caster::PREFIX_VIRTUAL . 'stages' => array_map(self::stage(...), $described->steps),
        ];
    }

    /**
     * @param array<mixed> $fields
     * @return array<mixed>
     */
    private static function invalid(object $invalid, array $fields): array
    {
        if (!$invalid instanceof Invalid) {
            return $fields;
        }
        $parts = [];
        foreach ($invalid->errors as $part => $error) {
            $parts[Caster::PREFIX_VIRTUAL . $part] = $error;
        }

        return $parts;
    }

    /**
     * A stage on a line: its kind when it is not a step, its name (or class), what it takes and
     * gives, and the pipelines it holds, by name.
     */
    private static function stage(StepDescription $step): string
    {
        $title = $step->name ?? self::shortTypes($step->label);
        // a nested pipeline is titled by its name already
        $held = array_diff(array_map(static fn ($pipeline): string => $pipeline->name, $step->holds), [$title]);

        return ($step->kind === 'step' || $step->kind === $title ? '' : "$step->kind ")
            . $title
            . ': ' . self::shortTypes($step->inputType) . ' → ' . self::shortTypes($step->outputType)
            . ($held === [] ? '' : ' (' . implode(', ', $held) . ')');
    }

    /** The classes a type names, without their namespaces: `Visitor|InvalidName`. */
    private static function shortTypes(string $type): string
    {
        return (string) preg_replace('/\\\\?(?:\w+\\\\)+(\w+)/', '$1', $type);
    }

    /** Where a step named by its class is written (its `__invoke()`), relative to the project. */
    private function writtenAt(string $step): ?string
    {
        if (!class_exists($step)) {
            return null;
        }
        try {
            $method = new ReflectionMethod($step, '__invoke');
            $file = (string) $method->getFileName();
            $line = $method->getStartLine();
        } catch (ReflectionException) {
            $file = (string) new ReflectionClass($step)->getFileName();
            $line = false;
        }
        $root = "$this->root/";
        $file = str_starts_with($file, $root) ? substr($file, strlen($root)) : $file;

        return $line === false ? $file : "$file:$line";
    }
}
