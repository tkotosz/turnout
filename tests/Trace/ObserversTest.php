<?php

declare(strict_types=1);

namespace Turnout\Tests\Trace;

use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;
use Tkotosz\Types\Type;
use Turnout\Log\LogFailures;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;
use Turnout\Trace\Observers;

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
        $logger = new class extends AbstractLogger {
            /** @var list<array<array-key, mixed>> */
            public array $contexts = [];

            /** @param array<array-key, mixed> $context */
            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->contexts[] = $context;
            }
        };

        self::breaking()->run(1, new LogFailures($logger));

        $context = $logger->contexts[0] ?? [];
        self::assertSame('Throws', $context['step'] ?? null, 'its name, not its label');
        self::assertIsString($context['file'] ?? null);
        self::assertStringStartsWith(__FILE__ . ':', $context['file']);
    }

    /** @return Pipeline<int, never, BrokenPipe> */
    private static function breaking(): Pipeline
    {
        return Pipeline::for(Type::int(), 'Breaks')
            ->pipe(static fn (int $n): int => throw new RuntimeException('boom'), 'Throws');
    }
}
