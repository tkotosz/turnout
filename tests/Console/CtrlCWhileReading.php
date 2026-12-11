<?php

declare(strict_types=1);

namespace Turnout\Tests\Console;

use Turnout\Console\Interrupt;

/** An input stream that is interrupted by Ctrl+C while it is read, as a prompt is; it then reads empty. */
final class CtrlCWhileReading
{
    public static ?Interrupt $interrupt = null;

    /** @var resource|null set by PHP */
    public $context;

    public function stream_open(string $path, string $mode, int $options, ?string &$opened): bool
    {
        return true;
    }

    public function stream_read(int $count): string
    {
        self::$interrupt?->press();

        return "\n";
    }

    public function stream_eof(): bool
    {
        return false;
    }

    /** @return array<string, int> */
    public function stream_stat(): array
    {
        return [];
    }
}
