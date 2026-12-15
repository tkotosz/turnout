<?php

declare(strict_types=1);

namespace Turnout\Console\Tools;

/**
 * A pipeline `turnout map` shows: its document, and what it is in the project when that is known
 * (the console command's name, the class making it and where).
 */
final readonly class MapEntry
{
    /**
     * @param array<mixed> $document its `turnout.pipeline/1` document
     * @param ?string $command a console command's name (`users:sign-up`)
     * @param ?string $class the class making it: the application's, or the command's
     * @param ?string $file where that class makes it, relative to the project
     */
    public function __construct(
        public array $document,
        public ?string $command = null,
        public ?string $class = null,
        public ?string $file = null,
        public ?int $line = null,
    ) {
    }
}
