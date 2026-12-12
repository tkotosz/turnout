<?php

declare(strict_types=1);

namespace Turnout\Tests\Http;

use ArrayIterator;
use Generator;
use PHPUnit\Framework\TestCase;
use Turnout\Http\IterableStream;

/** A body read from chunks as they come: in pieces of any length, each chunk made only when needed. */
final class IterableStreamTest extends TestCase
{
    public function testItIsReadInPiecesOfAnyLength(): void
    {
        $stream = new IterableStream(['ab', 'cd', 'ef']);

        self::assertFalse($stream->eof());
        self::assertSame('', $stream->read(0));
        self::assertSame('abc', $stream->read(3));
        self::assertSame(3, $stream->tell());
        self::assertSame('', $stream->read(-1), 'nothing for a length below 0');
        self::assertFalse($stream->eof(), 'what was taken and not read yet is still to read');
        self::assertSame('def', $stream->read(3));
        self::assertSame(6, $stream->tell());
        self::assertTrue($stream->eof());
    }

    public function testAskingWhetherItEndedSkipsNothing(): void
    {
        $stream = new IterableStream(['abc', 'de']);

        self::assertSame('a', $stream->read(1));
        self::assertSame('', $stream->read(-1), 'nothing for a length below 0');
        self::assertSame('bc', $stream->read(2));
        self::assertFalse($stream->eof());
        self::assertSame('de', $stream->read(2), 'the chunk eof() looked at is still read');
        self::assertTrue($stream->eof());
    }

    public function testTextTakenButNotReadIsNotTheEndEvenAfterTheLastChunk(): void
    {
        $stream = new IterableStream(['ab']);

        self::assertSame('a', $stream->read(1));
        self::assertFalse($stream->eof());
        self::assertSame('b', $stream->read(1));
        self::assertTrue($stream->eof());
    }

    public function testEachChunkIsMadeOnlyWhenNeeded(): void
    {
        $made = [];
        $chunks = (static function () use (&$made): Generator {
            foreach (['ab', 'cd'] as $chunk) {
                $made[] = $chunk;
                yield $chunk;
            }
        })();
        $stream = new IterableStream($chunks);

        self::assertSame('ab', $stream->read(2));
        self::assertSame(['ab'], $made, 'the second chunk not made yet');
        self::assertSame('cd', $stream->read(2));
    }

    public function testAnIteratorIsReadFromItsStart(): void
    {
        $chunks = new ArrayIterator(['ab', 'cd']);
        $chunks->next();

        self::assertSame('abcd', new IterableStream($chunks)->getContents());
    }

    public function testItsContentsAreEveryChunkHoweverLong(): void
    {
        $long = str_repeat('x', 10000);

        self::assertSame("ab{$long}cd", new IterableStream(['ab', $long, 'cd'])->getContents());
        self::assertSame("ab{$long}cd", (string) new IterableStream(['ab', $long, 'cd']));
    }

    public function testClosedItHasNothingMore(): void
    {
        $stream = new IterableStream(['ab', 'cd']);
        $stream->read(1);
        $stream->close();

        self::assertTrue($stream->eof());
        self::assertSame('', $stream->read(2));
    }
}
