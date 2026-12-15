<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\ApplicationTester;
use Turnout\Console\Console;

/** `turnout map`, run in a project's folder or on a file listing pipelines. */
final class MapTest extends TestCase
{
    private const string PROJECT = __DIR__ . '/../Fixtures/Project';

    private const string PIPELINES = __DIR__ . '/../Fixtures/pipelines.php';

    public function testInAProjectItsApplicationItsRoutesAndItsCommands(): void
    {
        $tester = self::tester(self::PROJECT);

        self::assertSame(0, $tester->run(['command' => 'map']));
        self::assertSame(
            <<<'TEXT'
            Hello API  Api  Api.php:18
              choose (Api.php:21) [1 route] ✗NoneAccepted
              answered: NoneAccepted→No such route ⚡  BrokenPipe→Something broke

            GET /hello/{name}  SayHello  SayHello.php:18
              Greet ⚡ (Greet.php:19)

            hello:greet  GreetCommand  GreetCommand.php:17
              Greetings ✗TooFew ⚡ (Greetings.php:17)
              answered: TooFew→TooFew → Outcome ⚡ (GreetCommand.php:21)  BrokenPipe→Something broke

            TEXT,
            $tester->getDisplay(),
        );
    }

    public function testFilteredAndWithoutFiles(): void
    {
        $tester = self::tester(self::PROJECT);

        $tester->run(['command' => 'map', 'filter' => 'greet', '--no-files' => true]);

        self::assertSame(
            <<<'TEXT'
            hello:greet  GreetCommand
              Greetings ✗TooFew ⚡
              answered: TooFew→TooFew → Outcome ⚡  BrokenPipe→Something broke

            TEXT,
            $tester->getDisplay(),
        );
    }

    public function testNothingToShowIsSaid(): void
    {
        $filtered = self::tester(self::PROJECT);
        $filtered->run(['command' => 'map', 'filter' => 'nothing']);
        $none = sys_get_temp_dir() . '/turnout-map-' . bin2hex(random_bytes(4)) . '.php';
        file_put_contents($none, '<?php return [];');
        $empty = self::tester(sys_get_temp_dir());
        $empty->run(['command' => 'map', '--pipelines' => $none]);
        unlink($none);

        self::assertSame("No route or console command holds \"nothing\".\n", $filtered->getDisplay());
        self::assertSame("No routes or console commands here.\n", $empty->getDisplay());
    }

    public function testThePipelinesAFileReturns(): void
    {
        $tester = self::tester(sys_get_temp_dir());

        self::assertSame(0, $tester->run(['command' => 'map', '--pipelines' => self::PIPELINES]));
        self::assertSame(
            "Check\n  Word → Long|string ✗Long ⚡\n  answered: Long→Long → string ⚡\n",
            $tester->getDisplay(),
        );
    }

    public function testOutsideAProjectWithoutAFileItSaysSo(): void
    {
        $tester = self::tester(sys_get_temp_dir());

        self::assertSame(1, $tester->run(['command' => 'map']));
        self::assertStringContainsString('No project here', $tester->getDisplay());
    }

    private static function tester(string $folder): ApplicationTester
    {
        $application = Console::application($folder, dirname(__DIR__, 2) . '/vendor/autoload.php');
        $application->setAutoExit(false);

        return new ApplicationTester($application);
    }
}
