<?php

declare(strict_types=1);

namespace Turnout\Console\Tools\Tries;

use Turnout\Viewer\StepKeyword;

/** A step of a scenario as a feature file writes it, before it is matched to its definition. */
final readonly class Line
{
    /**
     * @param StepKeyword $keyword an `And`, a `But` or a `*` takes the keyword of the step before it
     * @param string $text the line, without its keyword
     * @param ?string $argument its table's rows (`| name | email |`, a row to a line), or its text
     *     block's text; null when it has none
     */
    public function __construct(
        public StepKeyword $keyword,
        public string $text,
        public ?string $argument = null,
    ) {
    }
}
