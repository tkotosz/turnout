<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Auth;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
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

    public function testPruningRemovesWhatEndedAtThisVerySecondAndWhatIsNotASession(): void
    {
        self::$folder = sys_get_temp_dir() . '/turnout-sessions-' . getmypid() . '-' . bin2hex(random_bytes(4));
        $sessions = new FileSessions(self::$folder, 60, static fn (): int => self::$now);
        $ending = $sessions->start('a');
        self::$now += 30;
        $staying = $sessions->start('b');
        file_put_contents(self::$folder . '/broken.json', '{"user": "c"}');
        self::$now += 30;

        self::assertSame(2, $sessions->prune(), 'the one ending now, and the one without an end');
        self::assertSame([self::$folder . '/' . hash('sha256', $staying->id) . '.json'], glob(self::$folder . '/*'));
        self::assertNull($sessions->find($ending->id));
    }

    public function testAFileThatIsNotASessionIsNoneAndLeftForPruning(): void
    {
        self::$folder = sys_get_temp_dir() . '/turnout-sessions-' . getmypid() . '-' . bin2hex(random_bytes(4));
        $sessions = new FileSessions(self::$folder, 60, static fn (): int => self::$now);
        $session = $sessions->start('a');
        $file = self::$folder . '/' . hash('sha256', $session->id) . '.json';

        foreach (['not JSON', '{"user": 7, "expires": 2000000}', '{"user": "a"}'] as $content) {
            file_put_contents($file, $content);
            self::assertNull($sessions->find($session->id), $content);
            self::assertFileExists($file, 'left for pruning');
        }
    }

    public function testInMemoryASessionLastsTwoWeeksToo(): void
    {
        $session = new InMemorySessions(now: static fn (): int => self::$now)->start('a');

        self::assertSame(self::$now + 14 * 24 * 3600, $session->expires);
    }

    public function testAFolderMadeForSessionsIsTheUsersOnlyAndASessionLastsTwoWeeks(): void
    {
        self::$folder = sys_get_temp_dir() . '/turnout-sessions-' . getmypid() . '-' . bin2hex(random_bytes(4));
        $session = new FileSessions(self::$folder, now: static fn (): int => self::$now)->start('a');

        self::assertSame(0o700, fileperms(self::$folder) & 0o777);
        self::assertSame(self::$now + 14 * 24 * 3600, $session->expires);
    }

    public function testAFolderThatCannotBeMadeIsSaid(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'turnout-not-a-folder');
        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage("The sessions' folder cannot be made: $file/sessions");
            new FileSessions("$file/sessions")->start('a');
        } finally {
            unlink($file);
        }
    }
}
