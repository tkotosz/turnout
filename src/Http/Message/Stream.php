<?php

declare(strict_types=1);

namespace Turnout\Http\Message;

use Psr\Http\Message\StreamInterface;

/** A PSR-7 stream over a PHP stream resource: a body read, written, or both. */
final class Stream implements StreamInterface
{
    /** @var resource|null null once closed or detached */
    private $resource;

    private ?int $size = null;

    private bool $seekable;

    private bool $readable;

    private bool $writable;

    /** @param resource $resource */
    public function __construct(mixed $resource)
    {
        if (!is_resource($resource) || get_resource_type($resource) !== 'stream') {
            throw new \InvalidArgumentException('A stream is made of a stream resource, ' . get_debug_type($resource) . ' given');
        }
        $this->resource = $resource;
        $meta = stream_get_meta_data($resource);
        $this->seekable = $meta['seekable'] && fseek($resource, 0, SEEK_CUR) === 0;
        $mode = $meta['mode'];
        $this->readable = str_contains($mode, 'r') || str_contains($mode, '+');
        $this->writable = strpbrk($mode, 'waxc+') !== false;
    }

    /** A stream in memory (on disk past 2 MB) holding the text, read from its start. */
    public static function of(string $content = ''): self
    {
        $resource = fopen('php://temp', 'r+');
        if ($resource === false) {
            throw new \RuntimeException('A temporary stream could not be opened');
        }
        fwrite($resource, $content);
        rewind($resource);

        return new self($resource);
    }

    public function __toString(): string
    {
        try {
            if ($this->isSeekable()) {
                $this->rewind();
            }

            return $this->getContents();
        } catch (\Throwable) {
            return '';
        }
    }

    public function close(): void
    {
        $resource = $this->detach();
        if (is_resource($resource)) {
            fclose($resource);
        }
    }

    public function detach()
    {
        $resource = $this->resource;
        $this->resource = null;
        $this->size = null;
        $this->seekable = $this->readable = $this->writable = false;

        return $resource;
    }

    public function getSize(): ?int
    {
        if ($this->resource === null) {
            return null;
        }
        if ($this->size === null) {
            $uri = stream_get_meta_data($this->resource)['uri'] ?? null;
            if (is_string($uri)) {
                clearstatcache(true, $uri);
            }
            $size = fstat($this->resource)['size'] ?? null;
            $this->size = is_int($size) ? $size : null;
        }

        return $this->size;
    }

    public function tell(): int
    {
        $position = ftell($this->attached());
        if ($position === false) {
            throw new \RuntimeException('The position in the stream could not be told');
        }

        return $position;
    }

    public function eof(): bool
    {
        return $this->resource === null || feof($this->resource);
    }

    public function isSeekable(): bool
    {
        return $this->seekable;
    }

    public function seek(int $offset, int $whence = SEEK_SET): void
    {
        $resource = $this->attached();
        if (!$this->seekable) {
            throw new \RuntimeException('The stream is not seekable');
        }
        if (fseek($resource, $offset, $whence) !== 0) {
            throw new \RuntimeException("The stream could not seek to $offset");
        }
    }

    public function rewind(): void
    {
        $this->seek(0);
    }

    public function isWritable(): bool
    {
        return $this->writable;
    }

    public function write(string $string): int
    {
        $resource = $this->attached();
        if (!$this->writable) {
            throw new \RuntimeException('The stream is not writable');
        }
        $this->size = null;
        $written = fwrite($resource, $string);
        if ($written === false) {
            throw new \RuntimeException('The stream could not be written to');
        }

        return $written;
    }

    public function isReadable(): bool
    {
        return $this->readable;
    }

    public function read(int $length): string
    {
        $resource = $this->attached();
        if (!$this->readable) {
            throw new \RuntimeException('The stream is not readable');
        }
        if ($length < 0) {
            throw new \RuntimeException('A length to read is not negative');
        }
        if ($length === 0) {
            return '';
        }
        $read = fread($resource, $length);
        if ($read === false) {
            throw new \RuntimeException('The stream could not be read');
        }

        return $read;
    }

    public function getContents(): string
    {
        $resource = $this->attached();
        if (!$this->readable) {
            throw new \RuntimeException('The stream is not readable');
        }
        $contents = stream_get_contents($resource);
        if ($contents === false) {
            throw new \RuntimeException('The stream could not be read');
        }

        return $contents;
    }

    public function getMetadata(?string $key = null): mixed
    {
        if ($this->resource === null) {
            return $key === null ? [] : null;
        }
        $meta = stream_get_meta_data($this->resource);

        return $key === null ? $meta : ($meta[$key] ?? null);
    }

    public function __destruct()
    {
        $this->close();
    }

    /** @return resource */
    private function attached()
    {
        if ($this->resource === null) {
            throw new \RuntimeException('The stream is closed or detached');
        }

        return $this->resource;
    }
}
