<?php

declare(strict_types=1);

namespace Turnout\Tests;

use LogicException;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Tkotosz\Container\Container;
use Tkotosz\Types\Type;
use Turnout\Pipeline\Observer;
use Turnout\Pipeline\Pipeline;
use Turnout\Pipelines;
use Turnout\Tests\Fixtures\Project\Salutation;
use Turnout\Tests\Fixtures\Project\SayHello;
use Turnout\Tests\Trace\KeptLog;
use Turnout\Tests\Trace\RunsObserver;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

/** A pipeline's classes made by the container, as the kernel does it: `Pipelines`, asked for like any service. */
final class PipelinesTest extends TestCase
{
    public function testTheClassesAPipelineNamesAreMadeByTheContainer(): void
    {
        $container = new Container([Salutation::class => new Salutation('Hi')]);

        $pipeline = $container->get(Pipelines::class)->resolve(new SayHello()());

        self::assertSame([], $pipeline->unresolved());
        self::assertSame('Hi, ada!', self::body($pipeline(self::request('/hello/ada'))));
    }

    public function testAClassMakingAPipelineIsResolvedWhereItIsNamed(): void
    {
        $container = new Container([Salutation::class => new Salutation('Hi')]);
        $outer = Pipeline::for(ServerRequestInterface::class, 'Outer')->pipe(SayHello::class);

        $pipeline = $container->get(Pipelines::class)->resolve($outer);

        self::assertSame([], $pipeline->unresolved());
        self::assertSame('Hi, alan!', self::body($pipeline(self::request('/hello/alan'))));
    }

    public function testAClassMakingAPipelineIsNamedAsWherePipelinesNameIt(): void
    {
        $container = new Container([Salutation::class => new Salutation('Hi')]);

        $pipeline = $container->get(Pipelines::class)->resolve(SayHello::class);

        self::assertSame('Hi, grace!', self::body($pipeline(self::request('/hello/grace'))));
    }

    public function testThePipelineAClassMakesIsRunOnTheInput(): void
    {
        $container = new Container([Salutation::class => new Salutation('Hi')]);

        $answer = $container->get(Pipelines::class)->run(SayHello::class, self::request('/hello/grace'));

        self::assertSame('Hi, grace!', self::body($answer));
    }

    public function testAPipelineBuiltByHandIsRunToo(): void
    {
        $container = new Container([Salutation::class => new Salutation('Hi')]);
        $byHand = Pipeline::for(ServerRequestInterface::class, 'By hand')->pipe(SayHello::class);

        $answer = $container->get(Pipelines::class)->run($byHand, self::request('/hello/linus'));

        self::assertSame('Hi, linus!', self::body($answer));
    }

    public function testARunIsKeptByTheContainersTracesUnderThePipelinesName(): void
    {
        $folder = self::folder();
        $container = new Container([
            Salutation::class => new Salutation('Hi'),
            Traces::class => new Traces($folder, Keep::Every, label: static fn (): string => 'Greets ada'),
        ]);

        $container->get(Pipelines::class)->run(SayHello::class, self::request('/hello/ada'));

        $runs = new Traces($folder)->runs('Say hello');
        self::remove($folder);
        self::assertSame(['Greets ada'], array_column($runs, 'label'), 'its name, Pipeline::for(…, \'Say hello\')');
    }

    public function testTheContainersObserverIsToldOnceWithTheRunsId(): void
    {
        $folder = self::folder();
        $observer = new RunsObserver();
        $container = new Container([
            Salutation::class => new Salutation('Hi'),
            Observer::class => $observer,
            Traces::class => new Traces($folder, Keep::Every),
        ]);

        $container->get(Pipelines::class)->run(SayHello::class, self::request('/hello/ada'));

        $id = new Traces($folder)->runs('Say hello')[0]['id'] ?? null;
        self::remove($folder);
        self::assertSame(["started Say hello $id", 'ended value kept'], $observer->told);
    }

    public function testWithNoTracesNothingIsKeptAndTheObserverIsToldTheRunHasNoId(): void
    {
        $observer = new RunsObserver();
        $container = new Container([Salutation::class => new Salutation('Hi'), Observer::class => $observer]);

        $container->get(Pipelines::class)->run(SayHello::class, self::request('/hello/ada'));

        self::assertSame(['started Say hello unrecorded', 'ended value not kept'], $observer->told);
    }

    public function testWhatBreaksIsLoggedWithTheRunsIdWhenTheContainerHasALogger(): void
    {
        $folder = self::folder();
        $log = new KeptLog();
        $container = new Container([
            LoggerInterface::class => $log,
            Traces::class => new Traces($folder, Keep::Failures),
        ]);
        $breaking = Pipeline::for(Type::int(), 'Breaks')
            ->pipe(static fn (int $n): int => throw new RuntimeException('boom'), 'Throws');

        $container->get(Pipelines::class)->run($breaking, 1);

        $id = new Traces($folder)->runs('Breaks')[0]['id'] ?? null;
        self::remove($folder);
        self::assertNotNull($id);
        self::assertSame($id, $log->contexts[0]['runId'] ?? null);
    }

    public function testResolvingKeepsNothing(): void
    {
        $folder = self::folder();
        $observer = new RunsObserver();
        $container = new Container([
            Salutation::class => new Salutation('Hi'),
            Observer::class => $observer,
            Traces::class => new Traces($folder, Keep::Every),
        ]);

        $container->get(Pipelines::class)->resolve(SayHello::class)(self::request('/hello/ada'));

        self::assertDirectoryDoesNotExist($folder, 'what runs the pipeline resolved keeps it, under a name of its own');
        self::assertSame([], $observer->told);
    }

    public function testAClassMakingNoPipelineIsAnError(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains(Salutation::class . ' makes no pipeline');
        // PHPStan reports it too, with tkotosz/turnout-phpstan; this is what happens when it runs anyway
        new Container()->get(Pipelines::class)->resolve(Salutation::class); // @phpstan-ignore turnout.className
    }

    public function testAContainerGivingNoObjectIsAnError(): void
    {
        $container = new class implements ContainerInterface {
            public function get(string $id): mixed
            {
                return 'not an object';
            }

            public function has(string $id): bool
            {
                return true;
            }
        };

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('The container gives no object for ' . SayHello::class);
        new Pipelines($container)->resolve(Pipeline::for(ServerRequestInterface::class)->pipe(SayHello::class));
    }

    private static function folder(): string
    {
        return sys_get_temp_dir() . '/turnout-pipelines-' . bin2hex(random_bytes(4));
    }

    private static function remove(string $folder): void
    {
        array_map(unlink(...), glob("$folder/*/*.json") ?: []);
        array_map(rmdir(...), glob("$folder/*", GLOB_ONLYDIR) ?: []);
        if (is_dir($folder)) {
            rmdir($folder);
        }
    }

    private static function request(string $path): ServerRequestInterface
    {
        return new Psr17Factory()->createServerRequest('GET', $path);
    }

    private static function body(mixed $answer): string
    {
        self::assertInstanceOf(ResponseInterface::class, $answer);

        return (string) $answer->getBody();
    }
}
