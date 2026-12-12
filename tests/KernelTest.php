<?php

declare(strict_types=1);

namespace Turnout\Tests;

use LogicException;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tkotosz\Container\CannotBuild;
use Turnout\Kernel;
use Turnout\Tests\Fixtures\Project\Salutation;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

/** A project booted from its folder: its application built by the container, answering requests. */
final class KernelTest extends TestCase
{
    private const string PROJECT = __DIR__ . '/Fixtures/Project';

    public function testTheApplicationTheServicesNameAnswersARequest(): void
    {
        $kernel = Kernel::boot(self::PROJECT);

        $hello = $kernel->handle(new Psr17Factory()->createServerRequest('GET', '/hello/ada'));
        $missing = $kernel->handle(new Psr17Factory()->createServerRequest('GET', '/nowhere'));

        self::assertSame([200, 'Hello, ada!'], [$hello->getStatusCode(), (string) $hello->getBody()]);
        self::assertSame(
            [404, '{"title":"Not Found","status":404}'],
            [$missing->getStatusCode(), (string) $missing->getBody()],
        );
        self::assertSame('Hello API', $kernel->app()->describe()->name);
    }

    public function testTheClassesTheApplicationNamesAreMadeByTheContainerOnceItIsBuilt(): void
    {
        self::assertSame([], Kernel::boot(self::PROJECT)->app()->unresolved());

        // a step the container cannot build fails when the application is built, before any request
        $kernel = Kernel::boot(
            self::PROJECT,
            [Salutation::class => static fn (): Salutation => throw new RuntimeException('no words today')],
        );
        $this->expectException(CannotBuild::class);
        $this->expectExceptionMessage('Greet');
        $kernel->app();
    }

    public function testTheServicesGivenGoOverThoseOfTheProject(): void
    {
        $kernel = Kernel::boot(self::PROJECT, [Salutation::class => new Salutation('Hi')]);

        self::assertSame(
            'Hi, ada!',
            (string) $kernel->handle(new Psr17Factory()->createServerRequest('GET', '/hello/ada'))->getBody(),
        );
    }

    public function testAServiceGivenAsNullIsTakenAway(): void
    {
        $kernel = Kernel::boot(self::PROJECT, [Traces::class => new Traces(sys_get_temp_dir())]);

        self::assertNotNull($kernel->traces());
        self::assertNull(Kernel::boot(self::PROJECT, [Traces::class => null])->traces());
    }

    public function testRunsAreKeptWhenTheServicesDefineTraces(): void
    {
        $folder = sys_get_temp_dir() . '/turnout-kernel-' . bin2hex(random_bytes(4));
        $kernel = Kernel::boot(self::PROJECT, [Traces::class => new Traces($folder, Keep::Every)]);

        $kernel->handle(new Psr17Factory()->createServerRequest('GET', '/hello/ada'));
        $labels = array_column(new Traces($folder)->runs('Hello API'), 'label');
        array_map(unlink(...), glob("$folder/*/*.json") ?: []);
        array_map(rmdir(...), glob("$folder/*", GLOB_ONLYDIR) ?: []);
        rmdir($folder);

        self::assertSame(['GET /hello/{name}'], $labels);
        self::assertNull(Kernel::boot(self::PROJECT)->traces(), 'none kept when the services do not define Traces');
    }

    public function testAFolderWithNoServicesIsNotAProject(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('there is no config/services.php');

        Kernel::boot(__DIR__);
    }

    public function testAnApplicationTheServicesDoNotNameIsAnError(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            'No application: config/services.php names its class, Application::class => Api::class',
        );

        Kernel::boot(__DIR__ . '/Fixtures/Unnamed')->app();
    }
}
