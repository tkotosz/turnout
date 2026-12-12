<?php

declare(strict_types=1);

namespace Turnout\Http;

use Generator;
use Iterator;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/**
 * A response's body written as it comes: the chunks of an iterable (a generator writing a CSV row
 * at a time), read once, in order. Not seekable, not writable; its size is not known. For
 * `Respond::stream()`.
 */
final class IterableStream implements StreamInterface
{
    /** @var Iterator<mixed, mixed>|null the chunks as given (`read()` skips one that is no string); null once closed */
    private ?Iterator $chunks;

    /** what has been taken from the chunks and not read yet */
    private string $buffer = '';

    private int $position = 0;

    /** whether the chunks have been started (a generator runs from its first read, not before) */
    private bool $started = false;

    /** whether the current chunk was taken: the next one is made only when it is needed */
    private bool $taken = false;

    /** @param iterable<string> $chunks */
    public function __construct(iterable $chunks)
    {
        $this->chunks = $chunks instanceof Iterator ? $chunks : (static fn (): Generator => yield from $chunks)();
    }

    /**
     * The chunks, at the one not taken yet: started, or moved on, only now that it is needed.
     *
     * @return Iterator<mixed, mixed>|null
     */
    private function chunks(): ?Iterator
    {
        if ($this->chunks === null) {
            return null;
        }
        if (!$this->started) {
            $this->started = true;
            $this->chunks->rewind();
        } elseif ($this->taken) {
            $this->taken = false;
            $this->chunks->next();
        }

        return $this->chunks;
    }

    public function __toString(): string
    {
        return $this->getContents();
    }

    public function close(): void
    {
        $this->chunks = null;
        $this->buffer = '';
    }

    /** @return null nothing underneath to give */
    public function detach()
    {
        $this->close();

        return null;
    }

    public function getSize(): ?int
    {
        return null;
    }

    public function tell(): int
    {
        return $this->position;
    }

    public function eof(): bool
    {
        if ($this->buffer !== '') {
            return false;
        }
        $chunks = $this->chunks();

        return $chunks === null || !$chunks->valid();
    }

    public function isSeekable(): bool
    {
        return false;
    }

    public function seek(int $offset, int $whence = SEEK_SET): void
    {
        throw new RuntimeException('A streamed body cannot be sought: it is written as it comes');
    }

    public function rewind(): void
    {
        $this->seek(0);
    }

    public function isWritable(): bool
    {
        return false;
    }

    public function write(string $string): int
    {
        throw new RuntimeException('A streamed body is not written to: it comes from its chunks');
    }

    public function isReadable(): bool
    {
        return true;
    }

    public function read(int $length): string
    {
        while (strlen($this->buffer) < $length) {
            $chunks = $this->chunks();
            if ($chunks === null || !$chunks->valid()) {
                break;
            }
            $chunk = $chunks->current();
            $this->buffer .= is_string($chunk) ? $chunk : '';
            $this->taken = true;
        }
        $read = substr($this->buffer, 0, max(0, $length));
        $this->buffer = substr($this->buffer, strlen($read));
        $this->position += strlen($read);

        return $read;
    }

    public function getContents(): string
    {
        $contents = '';
        while (!$this->eof()) {
            $contents .= $this->read(8192);
        }

        return $contents;
    }

    public function getMetadata(?string $key = null): mixed
    {
        return $key === null ? [] : null;
    }
}
