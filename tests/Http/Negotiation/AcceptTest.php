<?php

declare(strict_types=1);

namespace Turnout\Tests\Http\Negotiation;

use PHPUnit\Framework\TestCase;
use Turnout\Http\Negotiation\Accept;

/** An `Accept` header read: each range and its weight, the most specific range matching a type winning. */
final class AcceptTest extends TestCase
{
    public function testAnEmptyHeaderTakesAnything(): void
    {
        self::assertSame(1.0, Accept::of('')->weight('text/html'));
        self::assertSame(1.0, Accept::of('   ')->weight('text/html'), 'spaces only: empty');
    }

    public function testARangeThatIsNotOneIsSkippedTheRestRead(): void
    {
        self::assertSame(1.0, Accept::of('nonsense, text/html')->weight('text/html'));
    }

    public function testAWeightIsQWrittenInFull(): void
    {
        self::assertSame(0.5, Accept::of('text/html;q=0.5')->weight('text/html'));
        self::assertSame(0.5, Accept::of('text/html;Q=0.5')->weight('text/html'), 'Q in any case');
        self::assertSame(1.0, Accept::of('text/html;xq=0.5')->weight('text/html'), 'not q: no weight');
        self::assertSame(1.0, Accept::of('text/html;q=0.5x')->weight('text/html'), 'not a weight: none');
    }

    public function testATypeIsMatchedInAnyCaseAndWithoutSpaces(): void
    {
        self::assertSame(0.7, Accept::of('text/html;q=0.7')->weight(' TEXT/Html '));
    }

    public function testTheMostSpecificRangeWinsWhateverTheOrder(): void
    {
        $accept = Accept::of('*/*;q=0.2, text/*;q=0.6, text/html;q=0.8');
        $reversed = Accept::of('text/html;q=0.8, text/*;q=0.6, */*;q=0.2');

        foreach ([$accept, $reversed] as $one) {
            self::assertSame(
                [0.8, 0.6, 0.2],
                [$one->weight('text/html'), $one->weight('text/plain'), $one->weight('image/png')],
            );
        }
    }
}
