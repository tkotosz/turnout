<?php

declare(strict_types=1);

namespace Example\Tests\EndToEnd;

use Example\Domain\User;
use Example\Domain\Users;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;
use Turnout\Kernel;
use Turnout\Trace\Traces;

/** The question asked on the terminal: answered there, by --yes, or by nobody (-n). */
final class RemoveUsersCommandTest extends TestCase
{
    public function testTheUsersAreListedAndRemovedOnceConfirmed(): void
    {
        $console = self::console();
        $console->setInputs(['yes']);

        $exit = $console->run(['command' => 'users:remove', 'prefix' => 'a'], ['capture_stderr_separately' => true]);

        self::assertSame(0, $exit);
        self::assertStringContainsString('Remove these 2 users?', $console->getErrorOutput());
        self::assertStringNotContainsString('Remove these', $console->getDisplay(), 'asked on the error output');
        self::assertStringContainsString('Removed ada, alan.', $console->getDisplay());
        self::assertStringContainsString('Removing users 2/2', $console->getErrorOutput());
    }

    public function testNobodyToAnswerRemovesNothingAndNamesYes(): void
    {
        $console = self::console();

        $exit = $console->run(['command' => 'users:remove', 'prefix' => 'a'], ['interactive' => false]);

        self::assertSame(2, $exit);
        self::assertStringContainsString('none removed: answer yes, or pass --yes', $console->getDisplay());
    }

    public function testYesAnswersWithoutAsking(): void
    {
        $console = self::console();

        $exit = $console->run(
            ['command' => 'users:remove', 'prefix' => 'a', '--yes' => true],
            ['interactive' => false],
        );

        self::assertSame(0, $exit);
        self::assertStringContainsString('Removed ada, alan.', $console->getDisplay());
    }

    private static function console(): ApplicationTester
    {
        $kernel = Kernel::boot(dirname(__DIR__, 2), [Traces::class => null]);
        $users = $kernel->container()->get(Users::class);
        $users->add(new User('ada', 'ada@example.com'));
        $users->add(new User('alan', 'alan@example.com'));
        $console = new Application();
        $console->setAutoExit(false);
        $console->addCommands($kernel->commands());

        return new ApplicationTester($console);
    }
}
