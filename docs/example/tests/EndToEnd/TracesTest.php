<?php

declare(strict_types=1);

namespace Example\Tests\EndToEnd;

use Example\Domain\NameTaken;
use Example\Domain\User;
use Example\Domain\UserNotFound;
use Example\Domain\Users;
use PHPUnit\Framework\TestCase;
use Turnout\Kernel;
use Turnout\Testing\Requests;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

/** Each request's run kept, labeled with the route it took. */
final class TracesTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/traces-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob("$this->folder/*/*.json") ?: []);
        array_map(rmdir(...), glob("$this->folder/*") ?: []);
        rmdir($this->folder);
    }

    public function testEveryRunIsKeptByTheRouteItTook(): void
    {
        $kernel = Kernel::boot(dirname(__DIR__, 2), [
            Traces::class => new Traces($this->folder, Keep::Every),
            Users::class => self::down(),
        ]);

        foreach (['/hello/ada', '/goodbye', '/users/ada'] as $path) {
            $kernel->handle(Requests::get($path));
        }

        $runs = array_map(
            static fn (array $run): string => $run['label'] . ($run['failed'] ? ': something broke' : ''),
            new Traces($this->folder)->runs('Example API'),
        );
        self::assertSame(['GET /users/{name}: something broke', 'GET (no route)', 'GET /hello/{name}'], $runs);
    }

    public function testValuesAreKeptOnlyWhenAskedForWithSecretsMasked(): void
    {
        $kernel = Kernel::boot(dirname(__DIR__, 2), [
            Traces::class => new Traces($this->folder, Keep::Every, values: true),
        ]);

        $kernel->handle(Requests::withToken(Requests::get('/orders/7'), 't-ada'));

        $traces = new Traces($this->folder);
        $run = $traces->trace('Example API', $traces->runs('Example API')[0]['id']);
        self::assertIsArray($run);
        self::assertSame(
            ['@' => 'ServerRequest', 'method' => 'GET', 'path' => '/orders/7', 'headers' => ['Authorization' => '***']],
            $run['input']['full'] ?? null,
        );
    }

    /** Users whose store is down. */
    private static function down(): Users
    {
        return new class implements Users {
            public function find(string $name): User|UserNotFound
            {
                throw new \RuntimeException('the database is down');
            }

            public function add(User $user): User|NameTaken
            {
                throw new \RuntimeException('the database is down');
            }
        };
    }
}
