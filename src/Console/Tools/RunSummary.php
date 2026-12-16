<?php

declare(strict_types=1);

namespace Turnout\Console\Tools;

use Throwable;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Description\StepDescription;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\ObservesRuns;

/**
 * A run in `turnout shell`, told as it goes, then summed up in a line: the pipeline's name, the
 * stages it went through (those inside a stage left out), each with the rail it ended on (`✓` a
 * value, `✗` a domain error, `⚡` it threw, or gave the BrokenPipe of a stage inside it), how
 * long it took, and the run's id when its trace was kept (as `runStarted()` and `runEnded()` say);
 * under it, the stage that threw, with its file and line.
 *
 *     Visit  CheckName ✓ › CountVisit ⚡  0.52 ms  run 20261215-222320-282692-92f1
 *       ⚡ CountVisit threw RuntimeException: the visits are down  src/CountVisit.php:21
 */
final class RunSummary implements ObservesRuns
{
    /** the run's id, when it is recorded */
    private ?string $id = null;

    /** whether its trace was kept */
    private bool $kept = false;

    /** how many stages are under way */
    private int $depth = 0;

    /** @var list<string> the stages the run went through, each with its mark */
    private array $stages = [];

    /** the stage that threw first (the innermost), with its exception */
    private ?string $threw = null;

    private readonly int|float $started;

    /** @param string $root the project's folder, its real path: files are given relative to it */
    public function __construct(private readonly string $name, private readonly string $root)
    {
        $this->started = hrtime(true);
    }

    public function runStarted(string $name, ?string $runId): void
    {
        $this->id = $runId;
    }

    public function runEnded(string $outcome, bool $kept): void
    {
        $this->kept = $kept;
    }

    public function started(StepDescription $step, mixed $input): void
    {
        $this->depth++;
    }

    public function gave(StepDescription $step, mixed $output): void
    {
        $mark = match (true) {
            $output instanceof BrokenPipe => '⚡',
            $output instanceof DomainError => '✗',
            default => '✓',
        };
        $this->ended($step, $mark);
    }

    public function failed(StepDescription $step, Throwable $exception): void
    {
        $this->threw ??= sprintf(
            '⚡ %s threw %s: %s%s',
            self::title($step),
            self::short($exception::class),
            $exception->getMessage(),
            $this->writtenAt($step),
        );
        $this->ended($step, '⚡');
    }

    /** The run's id, when its trace was kept; null otherwise. */
    public function keptId(): ?string
    {
        return $this->kept ? $this->id : null;
    }

    /** The run, summed up. */
    public function summary(): string
    {
        $line = $this->name . '  ' . ($this->stages === [] ? '(no stage ran)' : implode(' › ', $this->stages))
            . sprintf('  %.2f ms', (hrtime(true) - $this->started) / 1e6)
            . ($this->keptId() === null ? '' : "  run {$this->keptId()}");

        return $this->threw === null ? $line : "$line\n  $this->threw";
    }

    private function ended(StepDescription $step, string $mark): void
    {
        $this->depth--;
        if ($this->depth === 0) {
            $this->stages[] = self::title($step) . " $mark";
        }
    }

    /**
     * What people read: the name given; the pipeline a stage holds, by its name; a construct
     * holding several, by its kind; else the class (or function) without its namespace.
     */
    private static function title(StepDescription $step): string
    {
        return match (true) {
            $step->name !== null => $step->name,
            $step->holds === [] => self::short($step->label),
            count($step->holds) === 1 => array_values($step->holds)[0]->name,
            default => $step->kind,
        };
    }

    private static function short(string $class): string
    {
        $at = strrpos($class, '\\');

        return $at === false ? $class : substr($class, $at + 1);
    }

    /** Where the step is written, relative to the project, after two spaces; '' when it is not known. */
    private function writtenAt(StepDescription $step): string
    {
        if ($step->file === null) {
            return '';
        }
        $root = "$this->root/";
        $file = str_starts_with($step->file, $root) ? substr($step->file, strlen($root)) : $step->file;

        return "  $file" . ($step->line === null ? '' : ":$step->line");
    }
}
