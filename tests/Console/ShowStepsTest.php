<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;
use Tkotosz\Types\Type;
use Turnout\Console\ShowSteps;
use Turnout\Pipeline\Pipeline;

/** `--steps`: a run's steps written as they run, a nested pipeline as a heading, its steps under it. */
final class ShowStepsTest extends TestCase
{
    public function testANestedPipelineIsAHeadingAndAConstructAddsNone(): void
    {
        $double = Pipeline::for(Type::int(), 'Double')->pipe(static fn (int $n): int => $n * 2, 'Times two');
        $pipeline = Pipeline::for(Type::string(), 'Numbers')
            ->pipe(static fn (string $text): array => array_map(intval(...), explode(',', $text)), 'Split')
            ->pipe(Pipeline::for(Type::listOf(Type::int()), 'Double each')->pipe(Pipeline::each($double)))
            ->pipe(static fn (array $numbers): int => array_sum($numbers), 'Add up');
        $output = new BufferedOutput();

        self::assertSame(6, $pipeline->run('1,2', new ShowSteps($output)));

        $shown = $output->fetch();
        preg_match_all('/  (\d+\.\d) ms$/m', $shown, $times);
        self::assertCount(4, $times[1]);
        foreach ($times[1] as $ms) {
            self::assertLessThan(1000.0, (float) $ms, 'how long the step took, from its start');
        }
        $lines = (string) preg_replace('/  \d+\.\d ms$/m', '', $shown);
        self::assertSame(<<<'TEXT'
            ✓ Split
            Double each
              each Double
                ✓ Times two
                ✓ Times two
            ✓ Add up

            TEXT, $lines);
    }
}
