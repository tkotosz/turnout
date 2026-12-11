<?php

declare(strict_types=1);

namespace Turnout\Tests\Http;

use Turnout\Http\IfChanged;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Unchanged;

/** A step of the application's own reading the version with what it needs, as one made by the container would. */
final readonly class IfNoteChanged
{
    /** @param array<int, string> $versions each note's version, by its id */
    public function __construct(private array $versions)
    {
    }

    /**
     * @param Matched<array{id: int}> $matched
     * @return Matched<array{id: int}>|Unchanged
     */
    public function __invoke(Matched $matched): Matched|Unchanged
    {
        return IfChanged::check($matched, $this->versions[$matched->params['id']] ?? null);
    }
}
