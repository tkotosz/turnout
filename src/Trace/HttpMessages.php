<?php

declare(strict_types=1);

namespace Turnout\Trace;

use JsonException;
use Psr\Http\Message\MessageInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use Turnout\Pipeline\Trace\Describer;

/**
 * What a run keeps of PSR-7 messages, which keep their data private: a request as its method,
 * path, query, headers and body (parsed, or the text of it; JSON read as data), a response as its
 * status, headers and body. Each header as one line. Secrets in them (`Authorization`, `Cookie`,
 * a `password` field) are masked by the recorder afterward, by their names.
 */
final readonly class HttpMessages implements Describer
{
    /** how much of a body is read */
    private const int BODY = 8192;

    public function describe(object $value): ?array
    {
        return match (true) {
            $value instanceof ServerRequestInterface => array_filter([
                'method' => $value->getMethod(),
                'path' => $value->getUri()->getPath(),
                'query' => $value->getQueryParams(),
                'headers' => self::headers($value),
                'cookies' => $value->getCookieParams(),
                'body' => $value->getParsedBody() ?? self::body($value),
            ], static fn (mixed $field): bool => $field !== [] && $field !== '' && $field !== null),
            $value instanceof RequestInterface => array_filter([
                'method' => $value->getMethod(),
                'uri' => (string) $value->getUri(),
                'headers' => self::headers($value),
                'body' => self::body($value),
            ], static fn (mixed $field): bool => $field !== [] && $field !== ''),
            $value instanceof ResponseInterface => array_filter([
                'status' => $value->getStatusCode(),
                'headers' => self::headers($value),
                'body' => self::body($value),
            ], static fn (mixed $field): bool => $field !== [] && $field !== ''),
            $value instanceof UriInterface => ['uri' => (string) $value],
            default => null,
        };
    }

    /** @return array<string, string> each header as one line */
    private static function headers(MessageInterface $message): array
    {
        $headers = [];
        foreach ($message->getHeaders() as $name => $lines) {
            $headers[(string) $name] = implode(', ', $lines);
        }

        return $headers;
    }

    /**
     * The body: JSON read as data, any other text as it is (its start, if long); left where it
     * was, so the application reads it as before. A body that cannot be read twice is not read.
     */
    private static function body(MessageInterface $message): mixed
    {
        $stream = $message->getBody();
        if (!$stream->isSeekable() || !$stream->isReadable()) {
            return $stream->getSize() === 0 ? '' : '(a body that can be read once only: not kept)';
        }
        $at = $stream->tell();
        try {
            $stream->rewind();
            $text = $stream->read(self::BODY + 1);
        } finally {
            $stream->seek($at);
        }
        if (strlen($text) > self::BODY) {
            return substr($text, 0, self::BODY) . '…';
        }
        if (str_contains(strtolower($message->getHeaderLine('Content-Type')), 'json')) {
            try {
                return json_decode($text, true, 64, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                // not JSON after all: kept as text
            }
        }

        return $text;
    }
}
