<?php

declare(strict_types=1);

namespace Example\Tests\EndToEnd;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;
use Turnout\Kernel;
use Turnout\Trace\Traces;

/** The command line, on the commands the booted application gives. */
final class GreetCommandTest extends TestCase
{
    public function testItGreetsAsManyTimesAsAsked(): void
    {
        $tester = self::console();

        self::assertSame(0, $tester->run(['command' => 'hello:greet', 'name' => 'ada', '--times' => '2']));
        self::assertSame("Hello, ada!\nHello, ada!\n", $tester->getDisplay());
    }

    public function testAUsageProblemExitsWith2(): void
    {
        self::assertSame(2, self::console()->run(['command' => 'hello:greet', 'name' => 'ada', '--times' => '0']));
        self::assertSame(2, self::console()->run(['command' => 'hello:greet', 'name' => 'ada', '--times' => 'many']));
    }

    public function testAMissingArgumentIsSymfonysToReport(): void
    {
        self::assertSame(1, self::console()->run(['command' => 'hello:greet']));
    }

    private static function console(): ApplicationTester
    {
        $console = new Application();
        $console->setAutoExit(false);
        $console->addCommands(Kernel::boot(dirname(__DIR__, 2), [Traces::class => null])->commands());

        return new ApplicationTester($console);
    }
}
