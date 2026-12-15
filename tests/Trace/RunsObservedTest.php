<?php

declare(strict_types=1);

namespace Turnout\Tests\Trace;

use LogicException;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;
use Symfony\Component\Console\Application;
use Tkotosz\NoThrow\NoThrow;
use Tkotosz\Types\Type;
use Turnout\Http\Middleware;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Http\ServerError;
use Turnout\Kernel;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Observer;
use Turnout\Pipeline\Pipeline;
use Turnout\Testing\CommandLines;
use Turnout\Tests\Fixtures\Project\TooFew;
use Turnout\Trace\Keep;
use Turnout\Trace\ObservedRun;
use Turnout\Trace\Observers;
use Turnout\Trace\Traces;

/**
 * Every way the framework runs a pipeline tells the observers that observe runs of each run as a
 * whole, once: its name and id (when it is recorded) before it, how it ended and whether its file
 * was kept after it.
 */
final class RunsObservedTest extends TestCase
{
    private const string PROJECT = __DIR__ . '/../Fixtures/Project';

    private string $folder;

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/turnout-observed-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob("$this->folder/*/*.json") ?: []);
        array_map(rmdir(...), glob("$this->folder/*", GLOB_ONLYDIR) ?: []);
        if (is_dir($this->folder)) {
            rmdir($this->folder);
        }
    }

    public function testARunNothingRecordsHasNoIdAndIsNotKept(): void
    {
        $observer = new RunsObserver();

        $result = ObservedRun::run('Double', self::double(), 2, $observer);

        self::assertSame(4, $result);
        self::assertSame(['started Double unrecorded', 'ended value not kept'], $observer->told);
    }

    public function testADomainErrorEndsItAsAnError(): void
    {
        $observer = new RunsObserver();
        $refusing = Pipeline::for(Type::int(), 'Refuse')->pipe(static fn (int $n): TooFew => new TooFew($n));

        ObservedRun::run('Refuse', $refusing, 0, $observer);

        self::assertSame(['started Refuse unrecorded', 'ended error not kept'], $observer->told);
    }

    public function testAStageThatThrewEndsItBroken(): void
    {
        $observer = new RunsObserver();

        $result = ObservedRun::run('Breaks', self::breaking(), 1, $observer);

        self::assertInstanceOf(BrokenPipe::class, $result);
        self::assertSame(['started Breaks unrecorded', 'ended broken not kept'], $observer->told);
    }

    public function testAnExceptionLeavingTheRunEndsItThrownThenIsThrownOn(): void
    {
        $observer = new RunsObserver();

        try {
            ObservedRun::run('Wrong claim', self::wrongClaim(), 1, $observer);
            self::fail('thrown on');
        } catch (LogicException $exception) {
            self::assertSame('the claim was wrong', $exception->getMessage());
        }
        self::assertSame(['started Wrong claim unrecorded', 'ended thrown not kept'], $observer->told);
    }

    public function testObserversTellOnlyThoseThatObserveRuns(): void
    {
        $runs = new RunsObserver();
        $stages = new RecordingObserver();

        ObservedRun::run('Breaks', self::breaking(), 1, new Observers($stages, new Observers($runs)));

        self::assertSame(['started Breaks unrecorded', 'ended broken not kept'], $runs->told);
        self::assertSame(['Throws: boom'], $stages->failed, 'its stages, as before');
    }

    public function testTracesTellTheRunsIdAndThatItWasKept(): void
    {
        $observer = new RunsObserver();
        $traces = new Traces($this->folder, Keep::Every);

        $traces->run('Double', self::double(), 2, observer: $observer);

        $id = $traces->runs('Double')[0]['id'] ?? null;
        self::assertSame(["started Double $id", 'ended value kept'], $observer->told);
    }

    public function testARunRecordedButNotKeptHasAnIdAndIsToldSo(): void
    {
        $observer = new RunsObserver();

        new Traces($this->folder, Keep::Failures)->run('Double', self::double(), 2, observer: $observer);

        self::assertCount(2, $observer->told);
        self::assertMatchesRegularExpression('/^started Double \d{8}-\d{6}-\d{6}-[0-9a-f]{4}$/', $observer->told[0]);
        self::assertSame('ended value not kept', $observer->told[1]);
    }

    public function testAThrownRunIsToldOnceItIsKept(): void
    {
        $observer = new RunsObserver();
        $traces = new Traces($this->folder, Keep::Failures);

        try {
            $traces->run('Wrong claim', self::wrongClaim(), 1, observer: $observer);
            self::fail('thrown on');
        } catch (LogicException) {
        }

        $id = $traces->runs('Wrong claim')[0]['id'] ?? null;
        self::assertSame(["started Wrong claim $id", 'ended thrown kept'], $observer->told);
    }

    public function testARequestIsToldOnceUnderTheApplicationsName(): void
    {
        $observer = new RunsObserver();
        $kernel = Kernel::boot(self::PROJECT, [Observer::class => $observer]);

        $kernel->handle(new Psr17Factory()->createServerRequest('GET', '/hello/ada'));

        self::assertSame(['started Hello API unrecorded', 'ended value not kept'], $observer->told);
    }

    public function testATracedRequestIsToldOnceWithItsId(): void
    {
        $observer = new RunsObserver();
        $kernel = Kernel::boot(
            self::PROJECT,
            [Observer::class => $observer, Traces::class => new Traces($this->folder, Keep::Every)],
        );

        $kernel->handle(new Psr17Factory()->createServerRequest('GET', '/hello/ada'));

        $id = new Traces($this->folder)->runs('Hello API')[0]['id'] ?? null;
        self::assertSame(["started Hello API $id", 'ended value kept'], $observer->told);
    }

    public function testACommandIsToldOnceUnderItsPipelinesName(): void
    {
        $observer = new RunsObserver();

        CommandLines::run(self::console([Observer::class => $observer]), ['hello:greet', 'ada']);

        self::assertSame(['started Greet command unrecorded', 'ended value not kept'], $observer->told);
    }

    public function testATracedCommandIsToldOnceWithItsId(): void
    {
        $observer = new RunsObserver();
        $traces = new Traces($this->folder, Keep::Every);

        CommandLines::run(
            self::console([Observer::class => $observer, Traces::class => $traces]),
            ['hello:greet', 'ada', '--steps'],
        );

        $id = $traces->runs('Greet command')[0]['id'] ?? null;
        self::assertSame(["started Greet command $id", 'ended value kept'], $observer->told);
    }

    public function testAMiddlewareTellsTheRequestsItAnswersAndThoseItHandsOn(): void
    {
        $observer = new RunsObserver();
        $factory = new Psr17Factory();
        $orders = Pipeline::for(ServerRequestInterface::class, 'Orders')
            ->pipe(Route::get('/orders'))
            ->pipe(static fn (Matched $m): ResponseInterface => $factory->createResponse(200))
            ->pipeError(new ServerError($factory->createResponse(500)));
        $next = new class ($factory) implements RequestHandlerInterface {
            public function __construct(private readonly Psr17Factory $factory)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->factory->createResponse(404);
            }
        };
        $traces = new Traces($this->folder, Keep::Every);

        new Middleware($orders, $observer)->process($factory->createServerRequest('GET', '/orders'), $next);
        new Middleware($orders, $observer, $traces)->process($factory->createServerRequest('GET', '/users'), $next);

        self::assertSame(['started Orders unrecorded', 'ended value not kept'], array_slice($observer->told, 0, 2));
        self::assertMatchesRegularExpression('/^started Orders \d{8}-/', $observer->told[2] ?? '');
        self::assertSame('ended error not kept', $observer->told[3] ?? null, 'handed on: not its own, not kept');
    }

    /**
     * The project's console, its commands made by a kernel booted with these services.
     *
     * @param array<string, object> $services
     */
    private static function console(array $services): Application
    {
        $application = new Application();
        $application->setAutoExit(false);
        $application->addCommands(Kernel::boot(self::PROJECT, $services)->commands());

        return $application;
    }

    /** @return Pipeline<int, int, never> */
    private static function double(): Pipeline
    {
        return Pipeline::for(Type::int(), 'Double')->pipe(#[NoThrow] static fn (int $n): int => $n * 2);
    }

    /** @return Pipeline<int, never, BrokenPipe> */
    private static function breaking(): Pipeline
    {
        return Pipeline::for(Type::int(), 'Breaks')
            ->pipe(static fn (int $n): int => throw new RuntimeException('boom'), 'Throws');
    }

    /** @return Pipeline<int, string, never> a step that says it throws nothing, and throws */
    private static function wrongClaim(): Pipeline
    {
        $exception = new LogicException('the claim was wrong');

        return Pipeline::for(Type::int(), 'Wrong claim')
            // @phpstan-ignore noThrow.arrowFunction (a wrong claim, on purpose)
            ->pipe(#[NoThrow] static fn (int $n): string => throw $exception)
            ->pipeError(#[NoThrow] static fn (BrokenPipe $e): string => 'broken');
    }
}
