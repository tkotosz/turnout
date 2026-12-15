<?php

declare(strict_types=1);

namespace Turnout\Console\Tools\Tries;

use Turnout\Viewer\StepKeyword;

/** A step of a feature file being read (`FeatureFile`): its table's rows or its text block come after it. */
final class Step
{
    /** @var list<string> its table's rows, as written */
    public array $rows = [];

    /** @var ?list<string> its text block's lines; null when it has none */
    public ?array $block = null;

    /** @param string $line the line, without its keyword */
    public function __construct(public readonly StepKeyword $keyword, public readonly string $line)
    {
    }

    /** Its table's rows (a row to a line), or its text block's text; null when it has neither. */
    public function argument(): ?string
    {
        return match (true) {
            $this->block !== null => implode("\n", $this->block),
            $this->rows !== [] => implode("\n", $this->rows),
            default => null,
        };
    }
}
