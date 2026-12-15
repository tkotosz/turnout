<?php

declare(strict_types=1);

namespace Turnout\Tests\Trace;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tkotosz\Types\Type;
use Turnout\Log\LogFailures;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;
use Turnout\Trace\Keep;
use Turnout\Trace\ObservedRun;
use Turnout\Trace\Observers;
use Turnout\Trace\Traces;

/** Several observers told the same run; what breaks logged with where it broke. */
final class ObserversTest extends TestCase
{
    public function testEachObserverIsToldWhatBroke(): void
    {
        $first = new RecordingObserver();
        $second = new RecordingObserver();

        self::breaking()->run(1, new Observers($first, $second));

        self::assertSame(['Throws: boom'], $first->failed);
        self::assertSame(['Throws: boom'], $second->failed);
    }

    public function testWhatBreaksIsLoggedByTheStepsNameAndWhereItIsWritten(): void
    {
        $logger = new KeptLog();

        self::breaking()->run(1, new LogFailures($logger));

        $context = $logger->contexts[0] ?? [];
        self::assertSame('Throws', $context['step'] ?? null, 'its name, not its label');
        self::assertIsString($context['file'] ?? null);
        self::assertStringStartsWith(__FILE__ . ':', $context['file']);
    }

    public function testTheLogLineNamesTheRunWhenItIsRecorded(): void
    {
        $logger = new KeptLog();
        $folder = sys_get_temp_dir() . '/turnout-logged-' . bin2hex(random_bytes(4));

        new Traces($folder, Keep::Failures)->run('Breaks', self::breaking(), 1, observer: new LogFailures($logger));
        $files = glob("$folder/breaks/*.json") ?: [];
        array_map(unlink(...), glob("$folder/*/*.json") ?: []);
        array_map(rmdir(...), glob("$folder/*", GLOB_ONLYDIR) ?: []);
        rmdir($folder);

        $runId = $logger->contexts[0]['runId'] ?? null;
        self::assertIsString($runId);
        self::assertSame(["$folder/breaks/$runId.json"], $files, 'the file of the run kept');
        self::assertSame(['Something broke in {step} (run {runId}): {message}'], $logger->messages);
    }

    public function testARunNotRecordedHasNoRunId(): void
    {
        $logger = new KeptLog();

        ObservedRun::run('Breaks', self::breaking(), 1, new LogFailures($logger));

        self::assertArrayHasKey('runId', $logger->contexts[0] ?? []);
        self::assertNull($logger->contexts[0]['runId']);
        self::assertSame(['Something broke in {step}: {message}'], $logger->messages);
    }

    public function testARunInsideARunHasItsOwnIdAndTheOuterOneItsAgain(): void
    {
        $logger = new KeptLog();
        $logging = new LogFailures($logger);

        $logging->runStarted('Outer', 'outer-id');
        $logging->runStarted('Inner', 'inner-id');
        self::breaking()->run(1, $logging);
        $logging->runEnded('broken', true);
        self::breaking()->run(1, $logging);
        $logging->runEnded('broken', true);
        self::breaking()->run(1, $logging);

        self::assertSame(['inner-id', 'outer-id', null], array_column($logger->contexts, 'runId'));
    }

    /** @return Pipeline<int, never, BrokenPipe> */
    private static function breaking(): Pipeline
    {
        return Pipeline::for(Type::int(), 'Breaks')
            ->pipe(static fn (int $n): int => throw new RuntimeException('boom'), 'Throws');
    }
}
