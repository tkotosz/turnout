<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Auth;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Turnout\Http\Auth\FileSessions;
use Turnout\Http\Auth\InMemorySessions;
use Turnout\Http\Auth\Sessions;

/** Sessions start with an id no one can guess, are found while they last, and end. */
final class SessionsTest extends TestCase
{
    private static int $now = 1_000_000;

    private static string $folder = '';

    protected function setUp(): void
    {
        self::$now = 1_000_000;
    }

    protected function tearDown(): void
    {
        if (self::$folder !== '' && is_dir(self::$folder)) {
            array_map(unlink(...), glob(self::$folder . '/{,*/}*.json', GLOB_BRACE) ?: []);
            array_map(rmdir(...), glob(self::$folder . '/*', GLOB_ONLYDIR) ?: []);
            rmdir(self::$folder);
        }
        self::$folder = '';
    }

    /** @return iterable<string, array{Closure(): Sessions}> */
    public static function kinds(): iterable
    {
        $clock = static fn (): int => self::$now;
        yield 'in memory' => [static fn (): Sessions => new InMemorySessions(3600, $clock)];
        yield 'files' => [static function () use ($clock): Sessions {
            self::$folder = sys_get_temp_dir() . '/turnout-sessions-' . getmypid() . '-' . bin2hex(random_bytes(4));

            return new FileSessions(self::$folder, 3600, $clock);
        }];
    }

    /** @param Closure(): Sessions $make */
    #[DataProvider('kinds')]
    public function testASessionStartsIsFoundAndEnds(Closure $make): void
    {
        $sessions = $make();

        $session = $sessions->start('user-7');

        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $session->id);
        self::assertSame(['user-7', 1_003_600], [$session->user, $session->expires]);
        self::assertEquals($session, $sessions->find($session->id));
        self::assertNotSame($session->id, $sessions->start('user-7')->id);
        $sessions->end($session->id);
        self::assertNull($sessions->find($session->id));
        $sessions->end($session->id);
        self::assertNull($sessions->find('no-such-id'));
    }

    /** @param Closure(): Sessions $make */
    #[DataProvider('kinds')]
    public function testASessionEndsWhenItsLifetimeIsOver(Closure $make): void
    {
        $sessions = $make();
        $session = $sessions->start('user-7');

        self::$now += 3599;
        self::assertNotNull($sessions->find($session->id));
        self::$now += 1;
        self::assertNull($sessions->find($session->id));
    }

    public function testFilesAreNamedByAHashOfTheIdAndPruned(): void
    {
        self::$folder = sys_get_temp_dir() . '/turnout-sessions-' . getmypid() . '-' . bin2hex(random_bytes(4));
        $folder = self::$folder . '/deeper';
        $sessions = new FileSessions($folder, 60, static fn (): int => self::$now);
        $old = $sessions->start('a');
        self::$now += 30;
        $sessions->start('b');

        self::assertFileExists($folder . '/' . hash('sha256', $old->id) . '.json');
        self::$now += 31;
        self::assertSame(1, $sessions->prune());
        self::assertCount(1, glob($folder . '/*') ?: []);
    }
}
