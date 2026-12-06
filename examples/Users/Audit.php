<?php

declare(strict_types=1);

namespace Pipeline\Examples\Users;

/** Notes who was listed: a dead end on the value track, the lines go on unchanged. */
final class Audit
{
    /** @var list<string> */
    public array $notes = [];

    /** @param list<string> $lines */
    public function __invoke(array $lines): void
    {
        $this->notes[] = count($lines) . ' users listed';
    }
}
