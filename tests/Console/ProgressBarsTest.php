<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;
use Turnout\Console\ProgressBars;
use Turnout\Pipeline\Progress;

/** Progress drawn as bars: one per task, ended when it is done, a new one for the next task. */
final class ProgressBarsTest extends TestCase
{
    public function testABarEndsWhenItsTaskIsDoneAndTheNextTaskGetsItsOwn(): void
    {
        $output = new BufferedOutput();
        $bars = new ProgressBars($output);

        $bars->draw(new Progress(1, 3, 'Deleting'));
        $bars->draw(new Progress(3, 3, 'Deleting'));
        $bars->draw(new Progress(1, 2, 'Next'));

        self::assertSame(
            " Deleting 0/3 [>---------------------------]   0%\n"
            . " Deleting 3/3 [============================] 100%\n"
            . " Next 0/2 [>---------------------------]   0%",
            $output->fetch(),
        );
    }

    public function testItShowsHowFarItIs(): void
    {
        $output = new BufferedOutput();
        $bars = new ProgressBars($output);

        $bars->draw(new Progress(0, 3, 'Slow'));
        usleep(60_000); // a bar is drawn again at most every 40 ms
        $bars->draw(new Progress(2, 3, 'Slow'));

        self::assertStringEndsWith(' Slow 2/3 [==================>---------]  66%', $output->fetch());
    }

    public function testATaskWithoutATotalCountsWithoutEnding(): void
    {
        $output = new BufferedOutput();
        $bars = new ProgressBars($output);

        $bars->draw(new Progress(5));
        $bars->draw(new Progress(6));

        self::assertSame('    0 [>---------------------------]', $output->fetch(), 'no total, no end');
    }
}
