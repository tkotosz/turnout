<?php

declare(strict_types=1);

namespace Example\Presentation\Http\Notes;

use Example\Domain\Notes;
use Turnout\Http\IfChanged;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Unchanged;

/** Unchanged when the client has the note's version already: before the use case does any work. */
final readonly class UnlessUnchanged
{
    public function __construct(private Notes $notes)
    {
    }

    /**
     * @param Matched<array{id: int}> $matched
     * @return Matched<array{id: int}>|Unchanged
     */
    public function __invoke(Matched $matched): Matched|Unchanged
    {
        return IfChanged::check($matched, $this->notes->versionOf($matched->params['id']));
    }
}
