<?php

declare(strict_types=1);

namespace Turnout\Http\Message;

use Psr\Http\Message\MessageInterface;
use Psr\Http\Message\StreamInterface;

/**
 * What a request and a response share: the protocol version, the headers (names matched in any
 * case, kept as given), the body. Every change gives a new message.
 */
abstract class Message implements MessageInterface
{
    /** a header name: an RFC 7230 token */
    private const string NAME = '/^[a-zA-Z0-9\'`#$%&*+.^_|~!-]+$/D';

    /** a header value: visible characters, spaces and tabs, no line break */
    private const string VALUE = '/^[\x20\x09\x21-\x7E\x80-\xFF]*$/D';

    private string $protocol = '1.1';

    /** @var array<string, list<string>> the values by the name as given */
    private array $headers = [];

    /** @var array<string, string> the name as given, by its lower case */
    private array $names = [];

    private ?StreamInterface $body = null;

    public function getProtocolVersion(): string
    {
        return $this->protocol;
    }

    public function withProtocolVersion(string $version): static
    {
        $message = clone $this;
        $message->setProtocolVersion($version);

        return $message;
    }

    /** @return array<string, list<string>> */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function hasHeader(string $name): bool
    {
        return isset($this->names[strtolower($name)]);
    }

    /** @return list<string> */
    public function getHeader(string $name): array
    {
        $given = $this->names[strtolower($name)] ?? null;

        return $given === null ? [] : $this->headers[$given];
    }

    public function getHeaderLine(string $name): string
    {
        return implode(', ', $this->getHeader($name));
    }

    public function withHeader(string $name, $value): static
    {
        $message = clone $this;
        $message->setHeader($name, $value);

        return $message;
    }

    public function withAddedHeader(string $name, $value): static
    {
        $values = self::values($value);
        $message = clone $this;
        $message->setHeader($name, [...$this->getHeader(self::name($name)), ...$values]);

        return $message;
    }

    public function withoutHeader(string $name): static
    {
        $message = clone $this;
        $given = $message->names[strtolower($name)] ?? null;
        if ($given !== null) {
            unset($message->headers[$given], $message->names[strtolower($name)]);
        }

        return $message;
    }

    public function getBody(): StreamInterface
    {
        return $this->body ??= Stream::of();
    }

    public function withBody(StreamInterface $body): static
    {
        $message = clone $this;
        $message->body = $body;

        return $message;
    }

    /**
     * Sets a header in this message: while it is built (a constructor), or on a clone.
     *
     * @param mixed $value a string, a number, or a list of them
     */
    protected function setHeader(string $name, mixed $value, bool $first = false): void
    {
        $name = self::name($name);
        $values = self::values($value);
        $lower = strtolower($name);
        if (isset($this->names[$lower])) {
            unset($this->headers[$this->names[$lower]]);
        }
        $this->names[$lower] = $name;
        $this->headers = $first ? [$name => $values] + $this->headers : [...$this->headers, $name => $values];
    }

    /** @param array<string, string|list<string>> $headers */
    protected function setHeaders(array $headers): void
    {
        foreach ($headers as $name => $value) {
            $this->setHeader((string) $name, $value);
        }
    }

    protected function setBody(?StreamInterface $body): void
    {
        $this->body = $body;
    }

    protected function setProtocolVersion(string $version): void
    {
        $this->protocol = $version;
    }

    private static function name(mixed $name): string
    {
        if (!is_string($name) || preg_match(self::NAME, $name) !== 1) {
            throw new \InvalidArgumentException('A header name is a token (letters, digits and !#$%&\'*+-.^_`|~), ' . (is_string($name) ? "\"$name\"" : get_debug_type($name)) . ' given');
        }

        return $name;
    }

    /** @return list<string> */
    private static function values(mixed $value): array
    {
        $values = is_array($value) ? array_values($value) : [$value];
        if ($values === []) {
            throw new \InvalidArgumentException('A header has a value');
        }
        $checked = [];
        foreach ($values as $one) {
            if (!is_string($one) && !is_int($one) && !is_float($one)) {
                throw new \InvalidArgumentException('A header value is a string or a number, ' . get_debug_type($one) . ' given');
            }
            $text = trim((string) $one, " \t");
            if (preg_match(self::VALUE, $text) !== 1) {
                throw new \InvalidArgumentException('A header value has no line break or control character');
            }
            $checked[] = $text;
        }

        return $checked;
    }
}
