<?php

declare(strict_types=1);

namespace Turnout\Log;

use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;
use Stringable;
use Throwable;

/**
 * A PSR-3 logger as small as can be: one line per message, to a stream (the error output by
 * default, which PHP's server and containers collect). `{name}` in a message is replaced by the
 * context's value; an exception in the context (`exception`) is written with its class, message
 * and where it was thrown. Messages below the level given are left out. An application wanting
 * more (files rotated, a service) gives Monolog, or any PSR-3 logger, instead.
 */
final class StreamLogger extends AbstractLogger
{
    private const array LEVELS = [
        LogLevel::DEBUG => 0,
        LogLevel::INFO => 1,
        LogLevel::NOTICE => 2,
        LogLevel::WARNING => 3,
        LogLevel::ERROR => 4,
        LogLevel::CRITICAL => 5,
        LogLevel::ALERT => 6,
        LogLevel::EMERGENCY => 7,
    ];

    /** @var resource|null opened on the first message */
    private $stream = null;

    public function __construct(
        private readonly string $to = 'php://stderr',
        private readonly string $level = LogLevel::DEBUG,
    ) {
    }

    /** @param array<array-key, mixed> $context */
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $level = is_string($level) ? strtolower($level) : LogLevel::INFO;
        if ((self::LEVELS[$level] ?? 1) < (self::LEVELS[$this->level] ?? 0)) {
            return;
        }
        $text = preg_replace_callback('/\{([A-Za-z0-9_.]+)\}/', static function (array $match) use ($context): string {
            $value = $context[$match[1]] ?? null;

            return is_scalar($value) || $value instanceof Stringable ? (string) $value : $match[0];
        }, (string) $message) ?? (string) $message;
        $exception = $context['exception'] ?? null;
        if ($exception instanceof Throwable) {
            $text .= sprintf(
                ' [%s: %s at %s:%d]',
                $exception::class,
                $exception->getMessage(),
                $exception->getFile(),
                $exception->getLine(),
            );
        }
        $this->stream ??= fopen($this->to, 'a') ?: null;
        if ($this->stream !== null) {
            fwrite($this->stream, sprintf("[%s] %s: %s\n", date(DATE_ATOM), $level, str_replace("\n", ' ', $text)));
        }
    }
}
