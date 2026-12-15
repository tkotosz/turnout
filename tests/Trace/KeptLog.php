<?php

declare(strict_types=1);

namespace Turnout\Tests\Trace;

use Psr\Log\AbstractLogger;
use Stringable;

/** A logger keeping the messages it is given, as they are, and their contexts. */
final class KeptLog extends AbstractLogger
{
    /** @var list<string> */
    public array $messages = [];

    /** @var list<array<array-key, mixed>> */
    public array $contexts = [];

    /** @param array<array-key, mixed> $context */
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->messages[] = (string) $message;
        $this->contexts[] = $context;
    }
}
