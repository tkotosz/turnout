<?php

declare(strict_types=1);

namespace Turnout\Tests\Console\Tries;

use Behat\Gherkin\Node\PyStringNode;
use Behat\Gherkin\Node\TableNode;
use Countable;
use Traversable;

/** Methods of steps, as a context's, whose parameters say what a step takes (DefinitionsTest). */
final class Steps
{
    public function tableOrText(string|TableNode $rows): void
    {
    }

    /** @param Countable&Traversable<int, string> $second */
    public function otherTypesThenText(mixed $first, Countable&Traversable $second, ?PyStringNode $text): void
    {
    }
}
