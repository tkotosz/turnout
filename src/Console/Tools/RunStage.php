<?php

declare(strict_types=1);

namespace Turnout\Console\Tools;

/**
 * A stage a run went through, read from its trace's events (see RunReport): what it took, how it
 * ended, what happened in it (a question asked, the last progress), and the stages inside it.
 */
final class RunStage
{
    /** @var array<mixed>|null the event it ended with: `out`, or `failed` when it threw */
    public ?array $end = null;

    /** @var list<array<mixed>> its `asked` and `progress` events */
    public array $notes = [];

    /** @var list<self> */
    public array $inside = [];

    /** @param array<mixed> $in the event it started with */
    public function __construct(public readonly string $id, public readonly array $in)
    {
    }
}
