<?php

declare(strict_types=1);

namespace Example\Tests\EndToEnd;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;
use Turnout\Kernel;
use Turnout\Trace\Traces;

/** The command line, on the commands the booted application gives: the same use case as POST /users. */
final class CreateUserCommandTest extends TestCase
{
    public function testAUserIsCreated(): void
    {
        $console = self::console();

        $exit = $console->run(['command' => 'users:create', 'name' => 'ada', 'email' => 'ada@example.com']);

        self::assertSame(0, $exit);
        self::assertStringContainsString('Created ada (ada@example.com).', $console->getDisplay());
    }

    public function testEveryProblemIsToldAtOnceWithExitCode2(): void
    {
        $console = self::console();

        self::assertSame(2, $console->run(['command' => 'users:create', 'name' => 'a', 'email' => 'nope']));
        self::assertStringContainsString('name: at least 2 characters', $console->getDisplay());
        self::assertStringContainsString('email: an email address, with an @', $console->getDisplay());
    }

    public function testANameTakenExitsWith1(): void
    {
        $console = self::console();
        $console->run(['command' => 'users:create', 'name' => 'ada', 'email' => 'ada@example.com']);

        $exit = $console->run(['command' => 'users:create', 'name' => 'ada', 'email' => 'ada@example.org']);

        self::assertSame(1, $exit);
    }

    private static function console(): ApplicationTester
    {
        $console = new Application();
        $console->setAutoExit(false);
        $console->addCommands(Kernel::boot(dirname(__DIR__, 2), [Traces::class => null])->commands());

        return new ApplicationTester($console);
    }
}
