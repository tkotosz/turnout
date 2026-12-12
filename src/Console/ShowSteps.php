<?php

declare(strict_types=1);

namespace Turnout\Console;

use Symfony\Component\Console\Output\OutputInterface;
use Throwable;
use Turnout\Pipeline\Description\StepDescription;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\Observer;

/**
 * A command's steps written as they run (`--steps`), to the error output: a step when it is done,
 * with how it ended and how long it took; a nested pipeline as a heading when it starts, its steps
 * under it. A construct (each, all, choose) is the one step of the pipeline made for it, whose
 * name says it (`each Save a user`), so it adds no heading of its own.
 *
 *     ✓ ReadFile  0.4 ms
 *     Import users
 *       ✓ RowsOf  0.1 ms
 *       ✗ SaveUser → UserAlreadyExists  1.2 ms
 *       ✓ NoteConflict (answers the error)  0.0 ms
 *     ✓ EmailTaken (answers the error)  0.0 ms
 */
final class ShowSteps implements Observer
{
    /**
     * @var list<array{int|float, bool}> each step under way: when it started, and whether it is a heading; the
     *                                   innermost last
     */
    private array $started = [];

    public function __construct(private readonly OutputInterface $output)
    {
    }

    public function started(StepDescription $step, mixed $input): void
    {
        if (self::heading($step)) {
            $this->write(self::title($step));
        }
        $this->started[] = [hrtime(true), self::heading($step)];
    }

    public function gave(StepDescription $step, mixed $output): void
    {
        $ms = $this->done();
        if ($step->holds === []) {
            $this->write($output instanceof DomainError
                ? sprintf('✗ %s → %s  %s', self::title($step), self::short($output::class), $ms)
                : sprintf('✓ %s  %s', self::title($step), $ms));
        }
    }

    public function failed(StepDescription $step, Throwable $exception): void
    {
        $ms = $this->done();
        $this->write(sprintf(
            '! %s threw %s: %s  %s',
            self::title($step),
            self::short($exception::class),
            $exception->getMessage(),
            $ms,
        ));
    }

    /** The step under way is done: how long it took. */
    private function done(): string
    {
        [$started] = array_pop($this->started) ?? [hrtime(true), false];

        return sprintf('%.1f ms', (hrtime(true) - $started) / 1e6);
    }

    /** A line, indented once for each heading it is under. */
    private function write(string $line): void
    {
        $depth = count(array_filter($this->started, static fn (array $one): bool => $one[1]));
        $this->output->writeln(str_repeat('  ', $depth) . $line, OutputInterface::OUTPUT_RAW);
    }

    /** Whether the step is shown as a heading: it holds pipelines, and is not a construct. */
    private static function heading(StepDescription $step): bool
    {
        return $step->holds !== [] && in_array($step->kind, ['pipeline', 'step', 'tee', 'handler'], true);
    }

    /**
     * What people read: the name given; a nested pipeline's name; a construct's kind and its parts
     * (by name, or their pipelines' names); else the class (or function) without its namespace.
     */
    private static function title(StepDescription $step): string
    {
        $parts = array_keys($step->holds);
        $parts = array_filter($parts, is_string(...)) === $parts
            ? $parts
            : array_map(static fn ($held): string => $held->name, $step->holds);
        $title = match (true) {
            $step->name !== null => $step->name,
            self::heading($step) && count($parts) === 1 => (string) reset($parts),
            $step->holds !== [] => $step->kind . ': ' . implode(', ', array_unique($parts)),
            default => self::short($step->label),
        };

        return $step->kind === 'handler' ? "$title (answers the error)" : $title;
    }

    private static function short(string $class): string
    {
        $at = strrpos($class, '\\');

        return $at === false ? $class : substr($class, $at + 1);
    }
}
