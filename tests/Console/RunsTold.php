<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use Throwable;
use Turnout\Pipeline\Description\StepDescription;
use Turnout\Pipeline\ObservesRuns;

/** An observer of runs as a whole, keeping what it was told, for a test to read. */
final class RunsTold implements ObservesRuns
{
    /** @var list<array{string, string, string|bool|null}> */
    private static array $told = [];

    /** Nothing told yet. */
    public static function forget(): void
    {
        self::$told = [];
    }

    /**
     * What it was told, in order.
     *
     * @return list<array{string, string, string|bool|null}>
     * @phpstan-impure
     */
    public static function told(): array
    {
        return self::$told;
    }

    public function runStarted(string $name, ?string $runId): void
    {
        self::$told[] = ['started', $name, $runId];
    }

    public function runEnded(string $outcome, bool $kept): void
    {
        self::$told[] = ['ended', $outcome, $kept];
    }

    public function started(StepDescription $step, mixed $input): void
    {
    }

    public function gave(StepDescription $step, mixed $output): void
    {
    }

    public function failed(StepDescription $step, Throwable $exception): void
    {
    }
}
